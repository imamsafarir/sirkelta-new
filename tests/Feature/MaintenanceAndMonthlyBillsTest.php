<?php

use App\Models\User;
use App\Models\WebsiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Keuangan\Models\MonthlyBill;
use Modules\Keuangan\Models\Transaction;
use Modules\Keuangan\Models\Wallet;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->artisan('module:migrate Keuangan');
    $this->artisan('module:migrate WaSender');
    $this->artisan('module:migrate Solution');
    $this->seed();
});

test('only superadmin can toggle app maintenance mode', function () {
    $superadmin = User::role('superadmin')->firstOrFail();
    $regularUser = User::where('email', 'userkeuangan@sirkelta.test')->firstOrFail();
    $moduleAdmin = User::role('admin_keuangan')->first();

    $this->actingAs($regularUser)
        ->post(route('admin.website.app-maintenance.toggle'), [
            'app' => 'keuangan',
            'enabled' => true,
        ])
        ->assertForbidden();

    if ($moduleAdmin) {
        $this->actingAs($moduleAdmin)
            ->post(route('admin.website.app-maintenance.toggle'), [
                'app' => 'keuangan',
                'enabled' => true,
            ])
            ->assertForbidden();
    }

    $this->actingAs($superadmin)
        ->post(route('admin.website.app-maintenance.toggle'), [
            'app' => 'keuangan',
            'enabled' => true,
        ])
        ->assertRedirect();

    expect(WebsiteSetting::get('app_maintenance_keuangan'))->toBe('1');

    $this->actingAs($superadmin)
        ->post(route('admin.website.app-maintenance.toggle'), [
            'app' => 'keuangan',
            'enabled' => false,
        ])
        ->assertRedirect();

    expect(WebsiteSetting::get('app_maintenance_keuangan'))->toBe('0');
});

test('maintenance mode blocks non-superadmin users with 503 while superadmin keeps full access', function () {
    $superadmin = User::role('superadmin')->firstOrFail();
    $regularUser = User::where('email', 'userkeuangan@sirkelta.test')->firstOrFail();

    WebsiteSetting::set('app_maintenance_keuangan', '1');

    // Regular user gets 503 maintenance page
    $this->actingAs($regularUser)
        ->get(route('keuangan.dashboard'))
        ->assertStatus(503)
        ->assertInertia(fn ($page) => $page
            ->component('Portal/AppMaintenance')
            ->where('appKey', 'keuangan')
        );

    // Superadmin still gets 200 OK and sees app_maintenance.keuangan.enabled = true for floating pill
    $this->actingAs($superadmin)
        ->get(route('keuangan.dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('app_maintenance.keuangan.enabled', true)
        );

    // Reactivate -> regular user can access again
    WebsiteSetting::set('app_maintenance_keuangan', '0');

    $this->actingAs($regularUser)
        ->get(route('keuangan.dashboard'))
        ->assertOk();
});

test('user can manage monthly bills and 1-click pay deducts wallet and checks off current month only', function () {
    $user = User::where('email', 'userkeuangan@sirkelta.test')->firstOrFail();
    $wallet = Wallet::create([
        'user_id' => $user->id,
        'name' => 'BCA Utama',
        'type' => 'bank',
        'current_balance' => 1000000,
    ]);

    // Create monthly bill
    $this->actingAs($user)
        ->post(route('keuangan.monthly-bills.store'), [
            'name' => 'Token Listrik',
            'category' => 'Tagihan & Utilitas',
            'amount' => 200000,
            'due_day' => 5,
            'wallet_id' => $wallet->id,
        ])
        ->assertRedirect();

    $bill = MonthlyBill::where('user_id', $user->id)->where('name', 'Token Listrik')->firstOrFail();

    // Initially unpaid in current month and appears in shared unpaid bills
    $this->actingAs($user)
        ->get(route('keuangan.monthly-bills.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Keuangan::MonthlyBills/Index', false)
            ->where('summary.paid_count', 0)
            ->where('summary.unpaid_count', 1)
            ->where('keuangan_unpaid_bills.0.id', $bill->id)
        );

    // 1-click pay
    $this->actingAs($user)
        ->post(route('keuangan.monthly-bills.pay', $bill->id), [
            'wallet_id' => $wallet->id,
            'amount' => 205000,
            'transaction_date' => now()->format('Y-m-d'),
            'notes' => 'Plus admin 5rb',
        ])
        ->assertRedirect();

    $wallet->refresh();
    expect((float) $wallet->current_balance)->toBe(795000.0);

    // Checked off for current month
    $this->actingAs($user)
        ->get(route('keuangan.monthly-bills.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('summary.paid_count', 1)
            ->where('summary.unpaid_count', 0)
            ->where('bills.0.is_paid', true)
            ->has('keuangan_unpaid_bills', 0)
        );

    // Still unpaid for next month
    $nextMonth = now()->addMonth()->format('Y-m');
    $this->actingAs($user)
        ->get(route('keuangan.monthly-bills.index', ['month' => $nextMonth]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('summary.paid_count', 0)
            ->where('summary.unpaid_count', 1)
            ->where('bills.0.is_paid', false)
        );
});

test('normal expense transaction auto-checks monthly bill via suggestion id or description match', function () {
    $user = User::where('email', 'userkeuangan@sirkelta.test')->firstOrFail();
    $wallet = Wallet::create([
        'user_id' => $user->id,
        'name' => 'Dompet Tunai',
        'type' => 'cash',
        'current_balance' => 1500000,
    ]);

    $wifiBill = MonthlyBill::create([
        'user_id' => $user->id,
        'wallet_id' => $wallet->id,
        'name' => 'WiFi IndiHome',
        'category' => 'Tagihan & Utilitas',
        'amount' => 300000,
        'due_day' => 10,
        'is_active' => true,
    ]);

    $waterBill = MonthlyBill::create([
        'user_id' => $user->id,
        'wallet_id' => $wallet->id,
        'name' => 'Air PDAM',
        'category' => 'Tagihan & Utilitas',
        'amount' => 75000,
        'due_day' => 15,
        'is_active' => true,
    ]);

    // 1. Paid via smart suggestion chip (explicit monthly_bill_id)
    $this->actingAs($user)
        ->post(route('keuangan.transactions.store'), [
            'wallet_id' => $wallet->id,
            'monthly_bill_id' => $wifiBill->id,
            'type' => 'expense',
            'amount' => 300000,
            'category' => 'Tagihan & Utilitas',
            'description' => 'Bayar internet bulanan',
            'transaction_date' => now()->format('Y-m-d'),
        ])
        ->assertRedirect();

    // 2. Paid via regular typing with matching description (no monthly_bill_id passed)
    $this->actingAs($user)
        ->post(route('keuangan.transactions.store'), [
            'wallet_id' => $wallet->id,
            'type' => 'expense',
            'amount' => 80000,
            'category' => 'Tagihan & Utilitas',
            'description' => 'Bayar tagihan air pdam bulan ini',
            'transaction_date' => now()->format('Y-m-d'),
        ])
        ->assertRedirect();

    $waterTx = Transaction::where('user_id', $user->id)
        ->where('description', 'Bayar tagihan air pdam bulan ini')
        ->firstOrFail();

    expect($waterTx->monthly_bill_id)->toBe($waterBill->id);

    // Both bills are now automatically checked off!
    $this->actingAs($user)
        ->get(route('keuangan.monthly-bills.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('summary.paid_count', 2)
            ->where('summary.unpaid_count', 0)
            ->has('keuangan_unpaid_bills', 0)
        );
});
