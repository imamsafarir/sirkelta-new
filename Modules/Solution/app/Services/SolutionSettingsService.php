<?php

namespace Modules\Solution\Services;

use App\Models\WebsiteSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Keuangan\Models\Transaction;
use Modules\Keuangan\Models\Wallet;
use Modules\Solution\Models\SolutionOrder;

class SolutionSettingsService
{
    /**
     * Get all Sirkelta Solution operational, shipping, payment, and Keuangan integration settings.
     *
     * @return array<string, mixed>
     */
    public function getSettings(bool $includePrivateKeuanganConfig = false): array
    {
        $globalMidtransEnabled = (bool) ((int) WebsiteSetting::get('payment_midtrans_enabled', '0'));
        $globalManualEnabled = (bool) ((int) WebsiteSetting::get('payment_manual_enabled', '1'));

        $solutionMidtrans = (bool) ((int) WebsiteSetting::get('solution_payment_midtrans_enabled', '1'));
        $solutionManual = (bool) ((int) WebsiteSetting::get('solution_payment_manual_enabled', '1'));
        $solutionCod = (bool) ((int) WebsiteSetting::get('solution_payment_cod_enabled', '1'));

        $data = [
            'workshop_name' => (string) WebsiteSetting::get('solution_workshop_name', 'Workshop Sirkelta Solution'),
            'workshop_address' => (string) WebsiteSetting::get('solution_workshop_address', 'Jl. Utama Sirkelta No. 1, Jakarta'),
            'workshop_lat' => (float) WebsiteSetting::get('solution_workshop_lat', '-6.2000000'),
            'workshop_lng' => (float) WebsiteSetting::get('solution_workshop_lng', '106.8166660'),
            'shipping_base_fee' => (float) WebsiteSetting::get('solution_shipping_base_fee', '8000'),
            'shipping_base_km' => (float) WebsiteSetting::get('solution_shipping_base_km', '2'),
            'shipping_per_km_fee' => (float) WebsiteSetting::get('solution_shipping_per_km_fee', '2500'),
            'shipping_max_km' => (float) WebsiteSetting::get('solution_shipping_max_km', '30'),
            'shipping_free_min_order' => (float) WebsiteSetting::get('solution_shipping_free_min_order', '0'),
            'roundtrip_multiplier' => (float) WebsiteSetting::get('solution_roundtrip_multiplier', '1.8'),
            'payment' => [
                'midtrans_enabled' => $globalMidtransEnabled && $solutionMidtrans,
                'midtrans_toggle' => $solutionMidtrans,
                'global_midtrans_ready' => $globalMidtransEnabled,
                'midtrans_mode' => (string) WebsiteSetting::get('payment_midtrans_mode', 'sandbox'),
                'midtrans_client_key' => (string) WebsiteSetting::get('payment_midtrans_client_key', ''),
                'manual_enabled' => $globalManualEnabled && $solutionManual,
                'manual_toggle' => $solutionManual,
                'global_manual_ready' => $globalManualEnabled,
                'cod_enabled' => $solutionCod,
                'bank_name' => WebsiteSetting::getWithDefault('payment_bank_name'),
                'bank_account_number' => WebsiteSetting::getWithDefault('payment_bank_account_number'),
                'bank_account_holder' => WebsiteSetting::getWithDefault('payment_bank_account_holder'),
                'qris_merchant_name' => WebsiteSetting::getWithDefault('payment_qris_merchant_name'),
                'qris_image_path' => (string) WebsiteSetting::get('payment_qris_image_path', ''),
            ],
        ];

        if ($includePrivateKeuanganConfig) {
            $walletIdRaw = WebsiteSetting::get('solution_keuangan_wallet_id', '');
            $data['keuangan'] = [
                'sync_enabled' => (bool) ((int) WebsiteSetting::get('solution_keuangan_sync_enabled', '0')),
                'wallet_id' => $walletIdRaw !== '' && $walletIdRaw !== null ? (int) $walletIdRaw : null,
                'category' => (string) WebsiteSetting::get('solution_keuangan_category', 'Pendapatan Sirkelta Solution'),
            ];
        }

        return $data;
    }

    /**
     * Calculate road distance (OSRM with Haversine road-factor fallback) and shipping fee.
     *
     * @return array{distance_km: float, shipping_fee: float, within_limit: bool, max_km: float, source: string}
     */
    public function calculateShipping(
        float $fromLat,
        float $fromLng,
        float $toLat,
        float $toLng,
        string $logisticsChoice = 'pickup_delivery',
        float $subtotalAmount = 0.0
    ): array {
        $settings = $this->getSettings(false);
        $source = 'haversine';
        $distanceKm = null;

        try {
            $osrmUrl = sprintf(
                'https://router.project-osrm.org/route/v1/driving/%F,%F;%F,%F?overview=false',
                $fromLng,
                $fromLat,
                $toLng,
                $toLat
            );

            $response = Http::timeout(4)->acceptJson()->get($osrmUrl);
            if ($response->successful() && isset($response->json('routes')[0]['distance'])) {
                $meters = (float) $response->json('routes')[0]['distance'];
                $distanceKm = round($meters / 1000, 2);
                $source = 'osrm';
            }
        } catch (\Throwable) {
            // Fallback to Haversine below when offline or OSRM rate-limited
        }

        if ($distanceKm === null) {
            $straightKm = $this->haversineKm($fromLat, $fromLng, $toLat, $toLng);
            $distanceKm = round($straightKm * 1.25, 2);
        }

        $maxKm = (float) $settings['shipping_max_km'];
        $withinLimit = $maxKm <= 0 || $distanceKm <= $maxKm;

        if ($logisticsChoice === 'dropoff' || $logisticsChoice === 'digital') {
            return [
                'distance_km' => 0.0,
                'shipping_fee' => 0.0,
                'within_limit' => true,
                'max_km' => $maxKm,
                'source' => $source,
            ];
        }

        $freeMinOrder = (float) $settings['shipping_free_min_order'];
        if ($freeMinOrder > 0 && $subtotalAmount >= $freeMinOrder) {
            return [
                'distance_km' => $distanceKm,
                'shipping_fee' => 0.0,
                'within_limit' => $withinLimit,
                'max_km' => $maxKm,
                'source' => $source,
            ];
        }

        $baseFee = (float) $settings['shipping_base_fee'];
        $baseKm = (float) $settings['shipping_base_km'];
        $perKmFee = (float) $settings['shipping_per_km_fee'];

        $extraKm = max(0.0, ceil($distanceKm - $baseKm));
        $oneWayFee = $baseFee + ($extraKm * $perKmFee);

        $multiplier = $logisticsChoice === 'pickup_delivery'
            ? max(1.0, (float) $settings['roundtrip_multiplier'])
            : 1.0;

        $finalFee = (float) (ceil(($oneWayFee * $multiplier) / 500) * 500);

        return [
            'distance_km' => $distanceKm,
            'shipping_fee' => $finalFee,
            'within_limit' => $withinLimit,
            'max_km' => $maxKm,
            'source' => $source,
        ];
    }

    public function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusKm = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLng / 2) * sin($dLng / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadiusKm * $c;
    }

    /**
     * Automatically record paid SolutionOrder into the Superadmin-configured Sirkelta Keuangan wallet.
     * Strictly visible only to the owner of that wallet and accepted WalletShare recipients.
     */
    public function syncPaidOrderToKeuangan(SolutionOrder $order): ?Transaction
    {
        if ($order->payment_status !== 'paid' || (float) $order->total_amount <= 0) {
            return null;
        }

        if ($order->keuangan_transaction_id !== null) {
            return null;
        }

        $syncEnabled = (bool) ((int) WebsiteSetting::get('solution_keuangan_sync_enabled', '0'));
        $walletId = (int) WebsiteSetting::get('solution_keuangan_wallet_id', '0');

        if (! $syncEnabled || $walletId <= 0) {
            return null;
        }

        $category = (string) WebsiteSetting::get('solution_keuangan_category', 'Pendapatan Sirkelta Solution');

        return DB::transaction(function () use ($order, $walletId, $category): ?Transaction {
            $freshOrder = SolutionOrder::lockForUpdate()->find($order->id);
            if (! $freshOrder || $freshOrder->keuangan_transaction_id !== null) {
                return null;
            }

            $wallet = Wallet::lockForUpdate()->find($walletId);
            if (! $wallet) {
                return null;
            }

            $customerName = $freshOrder->user?->name ?? 'Pelanggan Sirkelta Solution';

            $tx = Transaction::create([
                'wallet_id' => $wallet->id,
                'user_id' => $wallet->user_id,
                'type' => 'income',
                'amount' => $freshOrder->total_amount,
                'category' => $category ?: 'Pendapatan Sirkelta Solution',
                'party_name' => $customerName,
                'description' => "Order {$freshOrder->order_number} - {$freshOrder->service_name}",
                'transaction_date' => ($freshOrder->paid_at ?? now())->toDateString(),
            ]);

            $wallet->increment('current_balance', (float) $freshOrder->total_amount);

            $freshOrder->update([
                'keuangan_transaction_id' => $tx->id,
            ]);

            return $tx;
        });
    }
}
