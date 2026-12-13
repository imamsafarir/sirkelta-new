<?php

namespace Modules\Solution\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SolutionService extends Model
{
    use HasFactory;

    protected $table = 'solution_services';

    protected $fillable = [
        'name',
        'slug',
        'category',
        'fulfillment_mode',
        'pricing_mode',
        'base_price',
        'payment_flow',
        'allow_cod',
        'allow_pickup_delivery',
        'allow_dropoff',
        'require_evidence_upload',
        'max_evidence_files',
        'description',
        'thumbnail_icon',
        'thumbnail_image',
        'custom_fields',
        'workflow_steps',
        'digital_file_path',
        'digital_access_url',
        'digital_notes',
        'is_active',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base_price' => 'decimal:2',
            'allow_cod' => 'boolean',
            'allow_pickup_delivery' => 'boolean',
            'allow_dropoff' => 'boolean',
            'require_evidence_upload' => 'boolean',
            'max_evidence_files' => 'integer',
            'custom_fields' => 'array',
            'workflow_steps' => 'array',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(SolutionOrder::class, 'service_id');
    }

    /**
     * Default human-readable workflow steps based on fulfillment & pricing mode.
     *
     * @return array<int, string>
     */
    public static function defaultWorkflowSteps(?string $fulfillmentMode = null, ?string $pricingMode = null): array
    {
        return match ($fulfillmentMode) {
            'workshop' => $pricingMode === 'quote'
                ? ['Diskusi', 'Drop-off / Jemput', 'Cek & Diagnosa', 'ACC / DP', 'Perbaikan', 'Ambil / Antar', 'Selesai']
                : ['Diskusi & Form', 'Drop-off / Jemput', 'ACC & Bayar', 'Pengerjaan', 'Ambil / Antar', 'Selesai'],
            'onsite' => ['Jadwal & Lokasi', 'ACC', 'Tim Menuju Lokasi', 'Pengerjaan', 'Bayar', 'Selesai'],
            'point_to_point' => ['Detail & Lokasi', 'ACC & Bayar', 'Kurir Menjemput', 'Dalam Pengantaran', 'Selesai'],
            'creative' => ['Brief', 'ACC', 'Bayar', 'Pengerjaan Draft', 'Revisi', 'Kirim File Final', 'Selesai'],
            'digital_instant' => ['Bayar', 'Download', 'Selesai'],
            default => ['Diskusi', 'ACC & Bayar', 'Pengerjaan', 'Selesai'],
        };
    }

    /**
     * Resolve this service's custom workflow steps, falling back to sensible defaults.
     *
     * @return array<int, string>
     */
    public function resolvedWorkflowSteps(): array
    {
        $steps = is_array($this->workflow_steps)
            ? array_values(array_filter(array_map(fn ($s) => trim((string) $s), $this->workflow_steps)))
            : [];

        return count($steps) > 0
            ? $steps
            : self::defaultWorkflowSteps($this->fulfillment_mode, $this->pricing_mode);
    }

    /**
     * Ready-to-use service presets so admins can build any type of service in 1 click.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function presets(): array
    {
        return [
            'service_barang' => [
                'label' => 'Service Barang / Elektronik',
                'category' => 'Service & Perbaikan',
                'fulfillment_mode' => 'workshop',
                'pricing_mode' => 'quote',
                'base_price' => 0,
                'payment_flow' => 'pay_after_acc',
                'allow_cod' => true,
                'allow_pickup_delivery' => true,
                'allow_dropoff' => true,
                'require_evidence_upload' => true,
                'thumbnail_icon' => 'wrench',
                'workflow_steps' => ['Diskusi', 'Drop-off / Jemput', 'Cek & Diagnosa', 'ACC / DP', 'Perbaikan', 'Ambil / Antar', 'Selesai'],
                'custom_fields' => [
                    ['key' => 'device_brand', 'label' => 'Merk & Tipe Barang', 'type' => 'text', 'required' => true, 'placeholder' => 'Contoh: Laptop ASUS VivoBook 14 / HP Samsung A54'],
                    ['key' => 'issue_detail', 'label' => 'Keluhan / Kerusakan Detail', 'type' => 'textarea', 'required' => true, 'placeholder' => 'Ceritakan gejala kerusakan yang dialami...'],
                    ['key' => 'accessories_included', 'label' => 'Kelengkapan yang Disertakan', 'type' => 'text', 'required' => false, 'placeholder' => 'Contoh: Charger, Tas, Kardus'],
                ],
            ],
            'shoes_care' => [
                'label' => 'Shoes Care / Cuci Sepatu',
                'category' => 'Perawatan & Laundry',
                'fulfillment_mode' => 'workshop',
                'pricing_mode' => 'fixed',
                'base_price' => 45000,
                'payment_flow' => 'pay_after_acc',
                'allow_cod' => true,
                'allow_pickup_delivery' => true,
                'allow_dropoff' => true,
                'require_evidence_upload' => true,
                'thumbnail_icon' => 'sparkles',
                'workflow_steps' => ['Diskusi & Form', 'Drop-off / Jemput', 'ACC & Bayar', 'Pengerjaan', 'Ambil / Antar', 'Selesai'],
                'custom_fields' => [
                    [
                        'key' => 'shoe_material',
                        'label' => 'Jenis Bahan Sepatu',
                        'type' => 'select',
                        'required' => true,
                        'options' => [
                            ['label' => 'Canvas / Mesh Standar', 'price_delta' => 0],
                            ['label' => 'Leather / Kulit (+Rp 15.000)', 'price_delta' => 15000],
                            ['label' => 'Suede / Nubuck (+Rp 20.000)', 'price_delta' => 20000],
                        ],
                    ],
                    [
                        'key' => 'extra_treatment',
                        'label' => 'Layanan Tambahan (Opsional)',
                        'type' => 'checkbox',
                        'required' => false,
                        'options' => [
                            ['label' => 'Unyellowing Midsole (+Rp 25.000)', 'price_delta' => 25000],
                            ['label' => 'Anti-Bacterial & Parfum Premium (+Rp 10.000)', 'price_delta' => 10000],
                            ['label' => 'Express 24 Jam (+Rp 20.000)', 'price_delta' => 20000],
                        ],
                    ],
                ],
            ],
            'home_cleaning' => [
                'label' => 'Home Cleaning / Panggilan Lokasi',
                'category' => 'Layanan Rumah & Lokasi',
                'fulfillment_mode' => 'onsite',
                'pricing_mode' => 'fixed',
                'base_price' => 85000,
                'payment_flow' => 'pay_after_acc',
                'allow_cod' => true,
                'allow_pickup_delivery' => false,
                'allow_dropoff' => false,
                'require_evidence_upload' => false,
                'thumbnail_icon' => 'home',
                'workflow_steps' => ['Jadwal & Lokasi', 'ACC', 'Tim Menuju Lokasi', 'Pengerjaan', 'Bayar', 'Selesai'],
                'custom_fields' => [
                    [
                        'key' => 'room_package',
                        'label' => 'Skala Area Pembersihan',
                        'type' => 'select',
                        'required' => true,
                        'options' => [
                            ['label' => 'Kamar Kos / Studio (1 Ruangan)', 'price_delta' => 0],
                            ['label' => 'Rumah Kecil / Apartemen 2BR (+Rp 65.000)', 'price_delta' => 65000],
                            ['label' => 'Rumah Keluarga Lengkap (+Rp 140.000)', 'price_delta' => 140000],
                        ],
                    ],
                    ['key' => 'visit_schedule', 'label' => 'Jadwal Tanggal & Jam Kunjungan', 'type' => 'datetime', 'required' => true, 'placeholder' => ''],
                    ['key' => 'special_notes', 'label' => 'Patokan Lokasi / Catatan Khusus', 'type' => 'textarea', 'required' => false, 'placeholder' => 'Contoh: Ada hewan peliharaan kucing, pagar warna hitam'],
                ],
            ],
            'delivery' => [
                'label' => 'Delivery / Kurir Antar Barang',
                'category' => 'Kurir & Pengiriman',
                'fulfillment_mode' => 'point_to_point',
                'pricing_mode' => 'fixed',
                'base_price' => 5000,
                'payment_flow' => 'pay_after_acc',
                'allow_cod' => true,
                'allow_pickup_delivery' => true,
                'allow_dropoff' => false,
                'require_evidence_upload' => true,
                'thumbnail_icon' => 'truck',
                'workflow_steps' => ['Detail & Lokasi', 'ACC & Bayar', 'Kurir Menjemput', 'Dalam Pengantaran', 'Selesai'],
                'custom_fields' => [
                    ['key' => 'item_description', 'label' => 'Jenis & Perkiraan Berat Barang', 'type' => 'text', 'required' => true, 'placeholder' => 'Contoh: Dokumen & Kue Ulang Tahun (~2 kg)'],
                    ['key' => 'recipient_info', 'label' => 'Nama & Nomor WA Penerima', 'type' => 'text', 'required' => true, 'placeholder' => 'Contoh: Budi - 0812xxxx'],
                ],
            ],
            'desain_logo' => [
                'label' => 'Jasa Desain & Pembuatan Logo',
                'category' => 'Kreatif & Desain Digital',
                'fulfillment_mode' => 'creative',
                'pricing_mode' => 'fixed',
                'base_price' => 150000,
                'payment_flow' => 'pay_after_acc',
                'allow_cod' => false,
                'allow_pickup_delivery' => false,
                'allow_dropoff' => false,
                'require_evidence_upload' => false,
                'thumbnail_icon' => 'palette',
                'workflow_steps' => ['Brief', 'ACC', 'Bayar', 'Pengerjaan Draft', 'Revisi', 'Kirim File Final', 'Selesai'],
                'custom_fields' => [
                    ['key' => 'brand_name', 'label' => 'Nama Brand / Usaha & Slogan', 'type' => 'text', 'required' => true, 'placeholder' => 'Contoh: Kopi Senja - Nikmat Tiap Tegukan'],
                    ['key' => 'style_brief', 'label' => 'Konsep Gaya & Warna yang Diinginkan', 'type' => 'textarea', 'required' => true, 'placeholder' => 'Jelaskan target pasar, warna dominan, atau referensi gaya desain...'],
                    [
                        'key' => 'source_files',
                        'label' => 'Paket File Master',
                        'type' => 'select',
                        'required' => true,
                        'options' => [
                            ['label' => 'PNG Transparan + PDF High-Res', 'price_delta' => 0],
                            ['label' => 'Lengkap + File Master Editable AI/EPS/SVG (+Rp 75.000)', 'price_delta' => 75000],
                        ],
                    ],
                ],
            ],
            'ebook_tutorial' => [
                'label' => 'Produk Digital (Ebook / Video Tutorial)',
                'category' => 'Ebook & Edukasi Digital',
                'fulfillment_mode' => 'digital_instant',
                'pricing_mode' => 'fixed',
                'base_price' => 79000,
                'payment_flow' => 'pay_upfront',
                'allow_cod' => false,
                'allow_pickup_delivery' => false,
                'allow_dropoff' => false,
                'require_evidence_upload' => false,
                'thumbnail_icon' => 'book-open',
                'workflow_steps' => ['Bayar', 'Download', 'Selesai'],
                'custom_fields' => [],
            ],
        ];
    }
}
