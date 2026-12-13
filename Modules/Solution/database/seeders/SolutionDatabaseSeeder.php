<?php

namespace Modules\Solution\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use Modules\Solution\Models\SolutionService;

class SolutionDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! Schema::hasTable('solution_services')) {
            return;
        }

        $presets = SolutionService::presets();

        $items = [
            [
                'slug' => 'service-elektronik-gadget',
                'name' => 'Service Laptop, HP & Barang Elektronik',
                'description' => 'Layanan pemeriksaan & perbaikan perangkat elektronik oleh teknisi berpengalaman. Tersedia antar sendiri maupun jemput-antar kurir.',
                'sort_order' => 1,
                ...$presets['service_barang'],
            ],
            [
                'slug' => 'shoes-care-deep-clean',
                'name' => 'Shoes Care & Cuci Sepatu Premium',
                'description' => 'Perawatan pencucian mendalam untuk sepatu sneakers, kulit, maupun suede agar kembali bersih, wangi, dan higienis.',
                'sort_order' => 2,
                ...$presets['shoes_care'],
            ],
            [
                'slug' => 'home-cleaning-panggilan',
                'name' => 'Home Cleaning & Bersih Ruangan',
                'description' => 'Tim kebersihan profesional datang langsung ke rumah, kos, atau kantor Anda sesuai jadwal yang dipilih.',
                'sort_order' => 3,
                ...$presets['home_cleaning'],
            ],
            [
                'slug' => 'kurir-delivery-instan',
                'name' => 'Delivery & Kurir Antar Jemput Barang',
                'description' => 'Pengiriman dokumen, makanan, atau paket antar titik lokasi secara aman dengan perhitungan jarak peta otomatis.',
                'sort_order' => 4,
                ...$presets['delivery'],
            ],
            [
                'slug' => 'jasa-desain-logo-bisnis',
                'name' => 'Jasa Desain Logo & Identitas Brand',
                'description' => 'Pembuatan logo profesional eksklusif untuk UMKM & perusahaan, diskusi revisi via Live Chat, dan file master siap cetak.',
                'sort_order' => 5,
                ...$presets['desain_logo'],
            ],
            [
                'slug' => 'ebook-panduan-skala-bisnis',
                'name' => 'Ebook & Video Tutorial Manajemen Bisnis UMKM',
                'description' => 'Panduan praktis menyusun pembukuan arus kas dan strategi pemasaran digital. Akses materi langsung terbuka otomatis setelah pembayaran.',
                'sort_order' => 6,
                'digital_access_url' => 'https://sirkelta.com',
                'digital_notes' => 'Terima kasih telah membeli! Silakan klik tautan materi untuk mulai mempelajari modul video & panduan.',
                ...$presets['ebook_tutorial'],
            ],
        ];

        foreach ($items as $item) {
            $slug = $item['slug'];
            unset($item['label'], $item['slug']);

            SolutionService::firstOrCreate(
                ['slug' => $slug],
                $item
            );
        }
    }
}
