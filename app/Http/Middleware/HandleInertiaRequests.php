<?php

namespace App\Http\Middleware;

use App\Models\WebsiteSetting;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Modules\Keuangan\Models\MonthlyBill;
use Modules\Keuangan\Models\Transaction;
use Modules\Keuangan\Models\Wallet;
use Modules\Keuangan\Models\WalletShare;
use Modules\Solution\Models\SolutionOrderMessage;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'username' => $request->user()->username,
                    'email' => $request->user()->email,
                    'referral_code' => $request->user()->referral_code,
                    'roles' => $request->user()->getRoleNames(),
                    'accessible_modules' => $request->user()->accessibleModules(),
                    'pro_modules' => $request->user()->proModules(),
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'app_maintenance' => fn () => [
                'keuangan' => [
                    'enabled' => WebsiteSetting::get('app_maintenance_keuangan', '0') === '1',
                    'message' => WebsiteSetting::get('app_maintenance_keuangan_message', ''),
                ],
                'wasender' => [
                    'enabled' => WebsiteSetting::get('app_maintenance_wasender', '0') === '1',
                    'message' => WebsiteSetting::get('app_maintenance_wasender_message', ''),
                ],
                'solution' => [
                    'enabled' => WebsiteSetting::get('app_maintenance_solution', '0') === '1',
                    'message' => WebsiteSetting::get('app_maintenance_solution_message', ''),
                ],
            ],
            'solution_unread' => function () use ($request) {
                $user = $request->user();
                if (! $user) {
                    return ['customer' => 0, 'admin' => 0];
                }

                $customerUnread = SolutionOrderMessage::where('sender_role', 'admin')
                    ->where('is_read', false)
                    ->whereHas('order', fn ($q) => $q->where('user_id', $user->id))
                    ->count();

                $adminUnread = $user->hasAnyRole(['superadmin', 'admin_solution'])
                    ? SolutionOrderMessage::where('sender_role', 'customer')
                        ->where('is_read', false)
                        ->count()
                    : 0;

                return [
                    'customer' => $customerUnread,
                    'admin' => $adminUnread,
                ];
            },
            'keuangan_wallets' => function () use ($request) {
                $user = $request->user();
                if (! $user || ! in_array('keuangan', $user->accessibleModules(), true)) {
                    return [];
                }

                $owned = $user->wallets()
                    ->select('id', 'name', 'current_balance', 'user_id')
                    ->orderBy('id')
                    ->get()
                    ->toBase()
                    ->map(fn ($w) => [
                        'id' => $w->id,
                        'name' => $w->name,
                        'current_balance' => (float) $w->current_balance,
                        'is_shared' => false,
                        'role' => 'owner',
                        'owner_username' => $user->username,
                    ]);

                $sharedActiveIds = WalletShare::where('user_id', $user->id)
                    ->where('status', 'accepted')
                    ->where('is_active', true)
                    ->where('role', 'edit')
                    ->pluck('wallet_id');

                $shared = Wallet::whereIn('id', $sharedActiveIds)
                    ->with('user:id,username')
                    ->get(['id', 'name', 'current_balance', 'user_id'])
                    ->toBase()
                    ->map(fn ($w) => [
                        'id' => $w->id,
                        'name' => $w->name,
                        'current_balance' => (float) $w->current_balance,
                        'is_shared' => true,
                        'role' => 'edit',
                        'owner_username' => $w->user?->username ?? 'user',
                    ]);

                return $owned->merge($shared)->values()->all();
            },
            'keuangan_unpaid_bills' => function () use ($request) {
                $user = $request->user();
                if (! $user || ! in_array('keuangan', $user->accessibleModules(), true)) {
                    return [];
                }

                $bills = MonthlyBill::where('user_id', $user->id)
                    ->where('is_active', true)
                    ->orderByRaw('CASE WHEN due_day IS NULL THEN 1 ELSE 0 END, due_day ASC, name ASC')
                    ->get(['id', 'name', 'category', 'amount', 'due_day', 'wallet_id']);

                if ($bills->isEmpty()) {
                    return [];
                }

                $monthStart = Carbon::now()->startOfMonth()->toDateString();
                $monthEnd = Carbon::now()->endOfMonth()->toDateString();

                $monthExpenses = Transaction::where('user_id', $user->id)
                    ->where('type', 'expense')
                    ->whereBetween('transaction_date', [$monthStart, $monthEnd])
                    ->get(['id', 'monthly_bill_id', 'description']);

                return $bills
                    ->filter(function (MonthlyBill $bill) use ($monthExpenses): bool {
                        if ($monthExpenses->firstWhere('monthly_bill_id', $bill->id)) {
                            return false;
                        }

                        $needle = mb_strtolower(trim($bill->name));
                        if ($needle === '') {
                            return true;
                        }

                        $matched = $monthExpenses->first(function (Transaction $tx) use ($needle): bool {
                            $desc = mb_strtolower(trim((string) ($tx->description ?? '')));

                            return $desc !== '' && str_contains($desc, $needle);
                        });

                        return ! $matched;
                    })
                    ->map(fn (MonthlyBill $bill) => [
                        'id' => $bill->id,
                        'name' => $bill->name,
                        'category' => $bill->category ?: 'Tagihan & Utilitas',
                        'amount' => (float) $bill->amount,
                        'due_day' => $bill->due_day,
                        'wallet_id' => $bill->wallet_id,
                    ])
                    ->values()
                    ->all();
            },
        ];
    }
}
