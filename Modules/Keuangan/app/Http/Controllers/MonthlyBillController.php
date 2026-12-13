<?php

namespace Modules\Keuangan\Http\Controllers;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Keuangan\Models\MonthlyBill;
use Modules\Keuangan\Models\Transaction;
use Modules\Keuangan\Models\Wallet;
use Modules\Keuangan\Models\WalletShare;

class MonthlyBillController extends Controller
{
    /**
     * Display monthly recurring bills checklist & payment status for the selected month.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $monthParam = (string) $request->query('month', now()->format('Y-m'));

        try {
            $monthDate = Carbon::createFromFormat('Y-m', $monthParam)->startOfMonth();
        } catch (\Throwable) {
            $monthDate = now()->startOfMonth();
        }

        $startOfMonth = $monthDate->copy()->startOfMonth()->toDateString();
        $endOfMonth = $monthDate->copy()->endOfMonth()->toDateString();

        $bills = MonthlyBill::where('user_id', $user->id)
            ->with('wallet:id,name')
            ->orderByDesc('is_active')
            ->orderByRaw('CASE WHEN due_day IS NULL THEN 99 ELSE due_day END')
            ->orderBy('name')
            ->get();

        $monthExpenses = Transaction::where('user_id', $user->id)
            ->where('type', 'expense')
            ->whereBetween('transaction_date', [$startOfMonth, $endOfMonth])
            ->with('wallet:id,name')
            ->latest('transaction_date')
            ->latest('id')
            ->get();

        $mappedBills = $bills->map(function (MonthlyBill $bill) use ($monthExpenses): array {
            $matchedTx = $monthExpenses->first(function (Transaction $tx) use ($bill): bool {
                if ($tx->monthly_bill_id !== null && (int) $tx->monthly_bill_id === (int) $bill->id) {
                    return true;
                }

                $desc = mb_strtolower(trim((string) $tx->description));
                $billName = mb_strtolower(trim((string) $bill->name));

                return $billName !== '' && $desc !== '' && str_contains($desc, $billName);
            });

            return [
                'id' => $bill->id,
                'name' => $bill->name,
                'category' => $bill->category,
                'amount' => (float) $bill->amount,
                'due_day' => $bill->due_day,
                'notes' => $bill->notes,
                'wallet_id' => $bill->wallet_id,
                'wallet_name' => $bill->wallet?->name,
                'is_active' => (bool) $bill->is_active,
                'is_paid' => $matchedTx !== null,
                'paid_transaction' => $matchedTx ? [
                    'id' => $matchedTx->id,
                    'amount' => (float) $matchedTx->amount,
                    'wallet_name' => $matchedTx->wallet?->name ?? 'Dompet',
                    'transaction_date' => $matchedTx->transaction_date?->format('d M Y'),
                    'description' => $matchedTx->description,
                ] : null,
            ];
        });

        $activeBills = $mappedBills->where('is_active', true)->values();
        $paidActive = $activeBills->where('is_paid', true);
        $unpaidActive = $activeBills->where('is_paid', false);

        $totalEstimated = (float) $activeBills->sum('amount');
        $totalPaidAmount = (float) $paidActive->sum(fn (array $b) => $b['paid_transaction']['amount'] ?? $b['amount']);
        $totalRemaining = (float) $unpaidActive->sum('amount');

        $summary = [
            'total_active' => $activeBills->count(),
            'paid_count' => $paidActive->count(),
            'unpaid_count' => $unpaidActive->count(),
            'total_estimated' => $totalEstimated,
            'total_paid' => $totalPaidAmount,
            'total_remaining' => $totalRemaining,
            'progress_percent' => $activeBills->count() > 0
                ? (int) round(($paidActive->count() / $activeBills->count()) * 100)
                : 0,
        ];

        $wallets = $this->getEditableWallets($user);

        return Inertia::render('Keuangan::MonthlyBills/Index', [
            'bills' => $mappedBills->values(),
            'wallets' => $wallets,
            'summary' => $summary,
            'currentMonth' => $monthDate->format('Y-m'),
            'currentMonthLabel' => $monthDate->translatedFormat('F Y'),
            'presets' => [
                ['name' => 'Token Listrik (PLN)', 'category' => 'Tagihan & Utilitas', 'amount' => 200000, 'due_day' => 5],
                ['name' => 'WiFi / Internet', 'category' => 'Tagihan & Utilitas', 'amount' => 300000, 'due_day' => 10],
                ['name' => 'Air PDAM', 'category' => 'Tagihan & Utilitas', 'amount' => 75000, 'due_day' => 15],
                ['name' => 'Sewa Kos / Kontrakan', 'category' => 'Tempat Tinggal', 'amount' => 1000000, 'due_day' => 1],
                ['name' => 'Pulsa & Paket Data', 'category' => 'Komunikasi', 'amount' => 100000, 'due_day' => 20],
            ],
        ]);
    }

    /**
     * Create a new recurring monthly bill.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:80'],
            'amount' => ['required', 'numeric', 'min:0'],
            'due_day' => ['nullable', 'integer', 'between:1,31'],
            'wallet_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:300'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'Nama biaya bulanan wajib diisi (contoh: Token Listrik, WiFi).',
            'amount.required' => 'Estimasi nominal bulanan wajib diisi.',
        ]);

        $walletId = $this->resolveOwnedOrEditableWalletId($user, $validated['wallet_id'] ?? null);

        MonthlyBill::create([
            'user_id' => $user->id,
            'wallet_id' => $walletId,
            'name' => trim($validated['name']),
            'category' => trim((string) ($validated['category'] ?? '')) ?: 'Tagihan & Utilitas',
            'amount' => (float) $validated['amount'],
            'due_day' => $validated['due_day'] ?? null,
            'notes' => isset($validated['notes']) ? trim((string) $validated['notes']) : null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        return back()->with('success', 'Biaya bulanan berhasil ditambahkan ke daftar tagihan rutin!');
    }

    /**
     * Update an existing recurring monthly bill.
     */
    public function update(Request $request, MonthlyBill $monthlyBill): RedirectResponse
    {
        abort_unless($monthlyBill->user_id === $request->user()->id, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:80'],
            'amount' => ['required', 'numeric', 'min:0'],
            'due_day' => ['nullable', 'integer', 'between:1,31'],
            'wallet_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:300'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $walletId = $this->resolveOwnedOrEditableWalletId($request->user(), $validated['wallet_id'] ?? null);

        $monthlyBill->update([
            'wallet_id' => $walletId,
            'name' => trim($validated['name']),
            'category' => trim((string) ($validated['category'] ?? '')) ?: 'Tagihan & Utilitas',
            'amount' => (float) $validated['amount'],
            'due_day' => $validated['due_day'] ?? null,
            'notes' => isset($validated['notes']) ? trim((string) $validated['notes']) : null,
            'is_active' => (bool) ($validated['is_active'] ?? $monthlyBill->is_active),
        ]);

        return back()->with('success', "Biaya bulanan \"{$monthlyBill->name}\" berhasil diperbarui.");
    }

    /**
     * Delete a recurring monthly bill.
     */
    public function destroy(Request $request, MonthlyBill $monthlyBill): RedirectResponse
    {
        abort_unless($monthlyBill->user_id === $request->user()->id, 403);

        $name = $monthlyBill->name;
        $monthlyBill->delete();

        return back()->with('success', "Biaya bulanan \"{$name}\" berhasil dihapus.");
    }

    /**
     * 1-Click record expense payment for a monthly bill (auto-checks it for the selected month).
     */
    public function pay(Request $request, MonthlyBill $monthlyBill): RedirectResponse
    {
        $user = $request->user();
        abort_unless($monthlyBill->user_id === $user->id, 403);

        $validated = $request->validate([
            'wallet_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:1'],
            'transaction_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:400'],
        ], [
            'wallet_id.required' => 'Pilih dompet pembayaran terlebih dahulu.',
            'amount.min' => 'Nominal pembayaran minimal Rp 1.',
        ]);

        $walletId = $this->resolveOwnedOrEditableWalletId($user, (int) $validated['wallet_id']);
        if (! $walletId) {
            return back()->withErrors(['wallet_id' => 'Anda tidak memiliki izin menggunakan dompet tersebut.']);
        }

        $wallet = Wallet::findOrFail($walletId);
        $amount = (float) $validated['amount'];
        $noteSuffix = trim((string) ($validated['notes'] ?? ''));
        $description = $noteSuffix !== '' ? "{$monthlyBill->name} — {$noteSuffix}" : $monthlyBill->name;

        DB::transaction(function () use ($user, $wallet, $monthlyBill, $amount, $validated, $description): void {
            Transaction::create([
                'wallet_id' => $wallet->id,
                'monthly_bill_id' => $monthlyBill->id,
                'user_id' => $user->id,
                'type' => 'expense',
                'amount' => $amount,
                'category' => $monthlyBill->category ?: 'Tagihan & Utilitas',
                'description' => $description,
                'transaction_date' => $validated['transaction_date'],
            ]);

            $wallet->decrement('current_balance', $amount);
        });

        Cache::forget("keuangan_dashboard_{$user->id}");
        Cache::forget("keuangan_dashboard_analytics_{$user->id}");

        return back()->with('success', "Pembayaran \"{$monthlyBill->name}\" tercatat & otomatis terceklis lunas bulan ini!");
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function getEditableWallets($user)
    {
        $owned = $user->wallets()->get(['id', 'name', 'current_balance'])->map(fn (Wallet $w) => [
            'id' => $w->id,
            'name' => $w->name,
            'current_balance' => (float) $w->current_balance,
            'is_shared' => false,
        ]);

        $sharedIds = WalletShare::where('user_id', $user->id)
            ->where('status', 'accepted')
            ->where('is_active', true)
            ->where('role', 'edit')
            ->pluck('wallet_id');

        $shared = Wallet::whereIn('id', $sharedIds)->get(['id', 'name', 'current_balance'])->map(fn (Wallet $w) => [
            'id' => $w->id,
            'name' => $w->name.' (Bersama)',
            'current_balance' => (float) $w->current_balance,
            'is_shared' => true,
        ]);

        return $owned->merge($shared)->values();
    }

    protected function resolveOwnedOrEditableWalletId($user, ?int $walletId): ?int
    {
        if (! $walletId) {
            return null;
        }

        $isOwned = Wallet::where('id', $walletId)->where('user_id', $user->id)->exists();
        if ($isOwned) {
            return $walletId;
        }

        $isSharedEditable = WalletShare::where('wallet_id', $walletId)
            ->where('user_id', $user->id)
            ->where('status', 'accepted')
            ->where('is_active', true)
            ->where('role', 'edit')
            ->exists();

        return $isSharedEditable ? $walletId : null;
    }
}
