<?php

use App\Models\PendingRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Keuangan\Models\Transaction;
use Modules\Keuangan\Models\Wallet;
use Modules\Solution\Models\SolutionOrder;
use Modules\Solution\Models\SolutionService;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->artisan('module:migrate Keuangan');
    $this->artisan('module:migrate WaSender');
    $this->artisan('module:migrate Solution');
    $this->seed();
});

test('every verified user sees Sirkelta Solution in portal and can browse starter catalog', function () {
    $customer = User::where('email', 'userkeuangan@sirkelta.test')->first();

    $portalRes = $this->actingAs($customer)->get(route('portal'));
    $portalRes->assertOk();
    $portalRes->assertInertia(fn ($page) => $page
        ->component('Portal/AppLauncher')
        ->where('apps.2.id', 'solution')
        ->where('apps.2.name', 'Sirkelta Solution')
        ->where('apps.2.has_access', true)
    );

    $catalogRes = $this->actingAs($customer)->get(route('solution.catalog'));
    $catalogRes->assertOk();
    expect(SolutionService::count())->toBeGreaterThanOrEqual(6);
});

test('customer can submit dynamic order with map ongkir and evidence, admin ACC unlocks payment, and settlement syncs privately to Superadmin Keuangan wallet', function () {
    Storage::fake('public');

    Http::fake([
        'router.project-osrm.org/*' => Http::response([
            'routes' => [
                ['distance' => 5200], // 5.2 km road distance
            ],
        ], 200),
    ]);

    $superadmin = User::where('email', 'superadmin@sirkelta.test')->first();
    $adminSolution = User::factory()->create(['email_verified_at' => now()]);
    $adminSolution->assignRole('admin_solution');

    $customer = User::where('email', 'userkeuangan@sirkelta.test')->first();

    // Superadmin creates a dedicated private Sirkelta Keuangan wallet and enables Solution sync
    $superWallet = Wallet::create([
        'user_id' => $superadmin->id,
        'name' => 'Kas Sirkelta Solution',
        'category_label' => 'USAHA JASA',
        'initial_balance' => 1000000,
        'current_balance' => 1000000,
        'icon' => 'wallet',
    ]);

    // admin_solution cannot modify Superadmin-only settings
    $this->actingAs($adminSolution)
        ->get(route('solution.admin.settings'))
        ->assertForbidden();

    $this->actingAs($superadmin)->put(route('solution.admin.settings.update'), [
        'workshop_name' => 'Workshop Pusat Sirkelta',
        'workshop_address' => 'Jl. Jenderal Sudirman No. 10',
        'workshop_lat' => -6.200000,
        'workshop_lng' => 106.816666,
        'shipping_base_fee' => 8000,
        'shipping_base_km' => 2,
        'shipping_per_km_fee' => 2500,
        'shipping_max_km' => 30,
        'shipping_free_min_order' => 0,
        'roundtrip_multiplier' => 2.0,
        'payment_midtrans_enabled' => false,
        'payment_manual_enabled' => true,
        'payment_cod_enabled' => true,
        'keuangan_sync_enabled' => true,
        'keuangan_wallet_id' => $superWallet->id,
        'keuangan_category' => 'Pendapatan Sirkelta Solution',
    ])->assertSessionHasNoErrors();

    $shoesService = SolutionService::where('slug', 'shoes-care-deep-clean')->firstOrFail();

    // 1. Customer submits order with dynamic options + photo evidence + pickup_delivery coordinates
    $orderRes = $this->actingAs($customer)->post(route('solution.orders.store', $shoesService->slug), [
        'logistics_choice' => 'pickup_delivery',
        'customer_phone' => '081234567890',
        'customer_notes' => 'Tolong bersihkan bagian suede hati-hati',
        'answers' => [
            'shoe_material' => 'Suede / Nubuck (+Rp 20.000)',
            'extra_treatment' => ['Anti-Bacterial & Parfum Premium (+Rp 10.000)'],
        ],
        'pickup_lat' => -6.230000,
        'pickup_lng' => 106.840000,
        'pickup_address' => 'Jl. Tebet Raya No. 25, Jakarta Selatan',
        'evidence_files' => [
            UploadedFile::fake()->image('sepatu-kotor.jpg'),
        ],
    ]);

    $order = SolutionOrder::where('user_id', $customer->id)->latest()->first();
    expect($order)->not->toBeNull();
    $orderRes->assertRedirect(route('solution.orders.show', $order));

    // Base 45,000 + Addons (20,000 + 10,000 = 30,000) + Shipping (5.2km -> ceil(3.2)=4 extra km -> (8,000 + 10,000) * 2.0 = 36,000) = 111,000
    expect((float) $order->base_price)->toBe(45000.0)
        ->and((float) $order->addons_amount)->toBe(30000.0)
        ->and((float) $order->distance_km)->toBe(5.2)
        ->and((float) $order->shipping_fee)->toBe(36000.0)
        ->and((float) $order->total_amount)->toBe(111000.0)
        ->and($order->status)->toBe('pending_review')
        ->and($order->canCustomerPay())->toBeFalse();

    // 2. Admin Solution reviews, adds notes & follow-up plan, and clicks ACC
    $this->actingAs($adminSolution)->post(route('solution.admin.orders.review', $order), [
        'status' => 'approved',
        'base_price' => 45000,
        'admin_adjustment_amount' => 5000, // extra stain removal
        'shipping_fee' => 36000,
        'admin_notes' => 'Noda oli cukup tebal, tambah treatment khusus Rp 5.000',
        'follow_up_plan' => 'Kurir jemput sore pukul 16.00 WIB',
    ])->assertSessionHasNoErrors();

    $order->refresh();
    expect($order->status)->toBe('approved')
        ->and((float) $order->total_amount)->toBe(116000.0)
        ->and($order->canCustomerPay())->toBeTrue();

    // 3. Customer uploads manual transfer proof
    $this->actingAs($customer)->post(route('solution.orders.pay', $order), [
        'payment_method' => 'manual_bank',
        'payment_proof' => UploadedFile::fake()->image('bukti-transfer.jpg'),
    ])->assertSessionHasNoErrors();

    $order->refresh();
    expect($order->payment_status)->toBe('pending_verification');

    // 4. Admin Solution confirms payment -> Paid & synced to Superadmin's Keuangan wallet
    $this->actingAs($adminSolution)->post(route('solution.admin.orders.confirm-payment', $order), [
        'action' => 'approve',
    ])->assertSessionHasNoErrors();

    $order->refresh();
    $superWallet->refresh();

    expect($order->payment_status)->toBe('paid')
        ->and($order->keuangan_transaction_id)->not->toBeNull()
        ->and((float) $superWallet->current_balance)->toBe(1116000.0);

    $keuanganTx = Transaction::find($order->keuangan_transaction_id);
    expect($keuanganTx)->not->toBeNull()
        ->and($keuanganTx->user_id)->toBe($superadmin->id)
        ->and((float) $keuanganTx->amount)->toBe(116000.0)
        ->and($superWallet->canUserView($superadmin))->toBeTrue()
        ->and($superWallet->canUserView($adminSolution))->toBeFalse()
        ->and($superWallet->canUserView($customer))->toBeFalse();
});

test('digital instant ebook product locks file download until paid and unlocks upon payment', function () {
    Storage::fake('local');
    Storage::fake('public');

    $superadmin = User::where('email', 'superadmin@sirkelta.test')->first();
    $customer = User::where('email', 'userkeuangan@sirkelta.test')->first();

    // Admin creates a new Ebook product with protected PDF file
    $this->actingAs($superadmin)->post(route('solution.admin.services.store'), [
        'name' => 'Ebook Masterclass Branding Logo',
        'category' => 'Ebook & Edukasi Digital',
        'fulfillment_mode' => 'digital_instant',
        'pricing_mode' => 'fixed',
        'base_price' => 95000,
        'payment_flow' => 'pay_upfront',
        'allow_cod' => false,
        'allow_pickup_delivery' => false,
        'allow_dropoff' => false,
        'require_evidence_upload' => false,
        'max_evidence_files' => 1,
        'description' => 'Panduan lengkap desain logo komersial.',
        'thumbnail_icon' => 'book-open',
        'custom_fields' => [],
        'digital_file' => UploadedFile::fake()->create('ebook-branding.pdf', 512, 'application/pdf'),
        'is_active' => true,
    ])->assertSessionHasNoErrors();

    $ebookService = SolutionService::where('name', 'Ebook Masterclass Branding Logo')->firstOrFail();

    // Customer orders the Ebook -> auto-approved for upfront payment, but still unpaid
    $this->actingAs($customer)->post(route('solution.orders.store', $ebookService->slug), [
        'logistics_choice' => 'digital',
    ])->assertSessionHasNoErrors();

    $order = SolutionOrder::where('service_id', $ebookService->id)->firstOrFail();
    expect($order->status)->toBe('approved')
        ->and($order->canCustomerPay())->toBeTrue()
        ->and($order->canCustomerAccessDeliverables())->toBeFalse();

    // Attempting to download before payment is strictly forbidden (403)
    $this->actingAs($customer)
        ->get(route('solution.orders.download', $order))
        ->assertForbidden();

    // Customer pays manually & admin approves -> status auto-completes & download unlocks
    $this->actingAs($customer)->post(route('solution.orders.pay', $order), [
        'payment_method' => 'manual_bank',
        'payment_proof' => UploadedFile::fake()->image('bukti-ebook.png'),
    ]);

    $this->actingAs($superadmin)->post(route('solution.admin.orders.confirm-payment', $order), [
        'action' => 'approve',
    ]);

    $order->refresh();
    expect($order->payment_status)->toBe('paid')
        ->and($order->status)->toBe('completed')
        ->and($order->canCustomerAccessDeliverables())->toBeTrue();

    $this->actingAs($customer)
        ->get(route('solution.orders.download', $order))
        ->assertOk();
});

test('per-transaction live chat allows customer and admin communication while blocking other customers', function () {
    $customer = User::where('email', 'userkeuangan@sirkelta.test')->first();
    $otherCustomer = User::where('email', 'userwasender@sirkelta.test')->first();
    $superadmin = User::where('email', 'superadmin@sirkelta.test')->first();

    $service = SolutionService::where('slug', 'jasa-desain-logo-bisnis')->firstOrFail();

    $this->actingAs($customer)->post(route('solution.orders.store', $service->slug), [
        'logistics_choice' => 'digital',
        'answers' => [
            'brand_name' => 'Kopi Nusantara',
            'style_brief' => 'Minimalis warna emas & hijau tua',
            'source_files' => 'PNG Transparan + PDF High-Res',
        ],
    ]);

    $order = SolutionOrder::where('user_id', $customer->id)->latest()->firstOrFail();

    // Customer sends message
    $this->actingAs($customer)
        ->postJson(route('solution.orders.messages.store', $order), [
            'message' => 'Halo kak, apakah bisa selesai dalam 3 hari?',
        ])
        ->assertOk()
        ->assertJsonPath('message.sender_role', 'customer');

    // Admin replies
    $this->actingAs($superadmin)
        ->postJson(route('solution.orders.messages.store', $order), [
            'message' => 'Siap kak, bisa kami kerjakan 3 hari kerja!',
            'as_admin' => true,
        ])
        ->assertOk()
        ->assertJsonPath('message.sender_role', 'admin');

    // Other customer cannot spy on or post to this order's chat
    $this->actingAs($otherCustomer)
        ->getJson(route('solution.orders.messages.index', $order))
        ->assertForbidden();

    $this->actingAs($otherCustomer)
        ->postJson(route('solution.orders.messages.store', $order), ['message' => 'Intip'])
        ->assertForbidden();

    // Owner customer fetches chat + live order snapshot
    $pollRes = $this->actingAs($customer)->getJson(route('solution.orders.messages.index', $order));
    $pollRes->assertOk()
        ->assertJsonCount(3, 'messages'); // 1 system + 1 customer + 1 admin
});

test('admin can define custom simple slug and guests visiting /s/{slug} land directly on order form after login or registration', function () {
    $superadmin = User::where('email', 'superadmin@sirkelta.test')->first();

    // 1. Admin creates service with custom simple slug "cuci-sepatu"
    $this->actingAs($superadmin)->post(route('solution.admin.services.store'), [
        'name' => 'Cuci Sepatu Kilat',
        'slug' => 'Cuci Sepatu', // auto-sanitized to "cuci-sepatu"
        'category' => 'Perawatan & Laundry',
        'fulfillment_mode' => 'workshop',
        'pricing_mode' => 'fixed',
        'base_price' => 40000,
        'payment_flow' => 'pay_after_acc',
        'allow_cod' => true,
        'allow_pickup_delivery' => true,
        'allow_dropoff' => true,
        'require_evidence_upload' => false,
        'max_evidence_files' => 5,
        'description' => 'Cuci cepat & bersih.',
        'thumbnail_icon' => 'sparkles',
        'custom_fields' => [],
        'is_active' => true,
    ])->assertSessionHasNoErrors();

    $service = SolutionService::where('slug', 'cuci-sepatu')->firstOrFail();
    $shortUrl = route('solution.public.order', 'cuci-sepatu');

    // 2. Existing user visits /s/cuci-sepatu as guest -> sees auth-gate entry page -> logs in -> lands on /s/cuci-sepatu -> opens chat (and reuses existing open chat!)
    $this->post('/logout');
    $this->get($shortUrl)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Solution::Public/ShortLinkEntry', false)
            ->where('service.slug', 'cuci-sepatu')
        )
        ->assertSessionHas('url.intended', $shortUrl)
        ->assertSessionHas('intended_solution_service.slug', 'cuci-sepatu');

    $this->post('/login', [
        'login' => 'userkeuangan@sirkelta.test',
        'password' => 'password',
    ])->assertRedirect($shortUrl);

    // Follow redirect to /s/cuci-sepatu -> creates chat-first order & opens chat room
    $existingUser = User::where('email', 'userkeuangan@sirkelta.test')->firstOrFail();
    $firstVisit = $this->get($shortUrl);
    $firstOrder = SolutionOrder::where('user_id', $existingUser->id)
        ->where('service_id', $service->id)
        ->firstOrFail();
    expect($firstOrder->status)->toBe('chatting');
    $firstVisit->assertRedirect(route('solution.orders.show', $firstOrder));

    // Visiting /s/cuci-sepatu again reuses the existing open chat instead of duplicating
    $secondVisit = $this->get($shortUrl);
    $secondVisit->assertRedirect(route('solution.orders.show', $firstOrder));
    expect(SolutionOrder::where('user_id', $existingUser->id)->where('service_id', $service->id)->count())->toBe(1);

    // 3. Brand new guest visits /s/cuci-sepatu -> registers -> clicks email confirmation & completes activation -> lands on /s/cuci-sepatu -> auto-opens live chat
    $this->post('/logout');
    $this->get($shortUrl)
        ->assertOk()
        ->assertSessionHas('url.intended', $shortUrl);

    $this->post('/register', [
        'email' => 'pembelibaru@example.com',
    ])->assertSessionHasNoErrors();

    $pending = PendingRegistration::where('email', 'pembelibaru@example.com')->firstOrFail();
    expect($pending->intended_url)->toBe($shortUrl);

    $rawToken = Str::random(64);
    $pending->update(['token' => hash('sha256', $rawToken)]);

    $this->post(route('register.complete.submit'), [
        'email' => 'pembelibaru@example.com',
        'token' => $rawToken,
        'name' => 'Pembeli Baru',
        'username' => 'pembelibaru',
        'password' => 'Sirkelta123!',
        'password_confirmation' => 'Sirkelta123!',
    ])->assertRedirect($shortUrl);

    $newUser = User::where('email', 'pembelibaru@example.com')->firstOrFail();
    $newUserChatRes = $this->get($shortUrl);
    $newUserOrder = SolutionOrder::where('user_id', $newUser->id)
        ->where('service_id', $service->id)
        ->firstOrFail();
    expect($newUserOrder->status)->toBe('chatting');
    $newUserChatRes->assertRedirect(route('solution.orders.show', $newUserOrder));
});

test('admin can upload and remove service cover thumbnail image and catalog exposes orders count and average rating', function () {
    Storage::fake('public');

    $superadmin = User::where('email', 'superadmin@sirkelta.test')->first();
    $customerA = User::where('email', 'userkeuangan@sirkelta.test')->first();
    $customerB = User::where('email', 'userwasender@sirkelta.test')->first();

    $this->actingAs($superadmin)->post(route('solution.admin.services.store'), [
        'name' => 'Jasa Foto Produk Katalog',
        'slug' => 'foto-produk',
        'category' => 'Kreatif & Desain Digital',
        'fulfillment_mode' => 'creative',
        'pricing_mode' => 'fixed',
        'base_price' => 120000,
        'payment_flow' => 'pay_after_acc',
        'allow_cod' => false,
        'allow_pickup_delivery' => false,
        'allow_dropoff' => false,
        'require_evidence_upload' => false,
        'max_evidence_files' => 3,
        'description' => 'Foto produk profesional 4:3.',
        'thumbnail_icon' => 'palette',
        'thumbnail_image' => UploadedFile::fake()->image('cover.jpg', 1200, 900),
        'custom_fields' => [],
        'is_active' => true,
    ])->assertSessionHasNoErrors();

    $service = SolutionService::where('slug', 'foto-produk')->firstOrFail();
    expect($service->thumbnail_image)->not->toBeNull();

    // Seed 2 completed rated orders + 1 active order + 1 cancelled order (cancelled should not count)
    SolutionOrder::create([
        'order_number' => SolutionOrder::generateOrderNumber(),
        'user_id' => $customerA->id,
        'service_id' => $service->id,
        'service_name' => $service->name,
        'fulfillment_mode' => 'creative',
        'logistics_choice' => 'digital',
        'status' => 'completed',
        'payment_status' => 'paid',
        'total_amount' => 120000,
        'rating' => 5,
        'review_comment' => 'Hasil foto tajam dan rapi!',
        'rated_at' => now(),
    ]);

    SolutionOrder::create([
        'order_number' => SolutionOrder::generateOrderNumber(),
        'user_id' => $customerB->id,
        'service_id' => $service->id,
        'service_name' => $service->name,
        'fulfillment_mode' => 'creative',
        'logistics_choice' => 'digital',
        'status' => 'completed',
        'payment_status' => 'paid',
        'total_amount' => 120000,
        'rating' => 4,
        'rated_at' => now(),
    ]);

    SolutionOrder::create([
        'order_number' => SolutionOrder::generateOrderNumber(),
        'user_id' => $customerA->id,
        'service_id' => $service->id,
        'service_name' => $service->name,
        'fulfillment_mode' => 'creative',
        'logistics_choice' => 'digital',
        'status' => 'in_progress',
        'payment_status' => 'paid',
        'total_amount' => 120000,
    ]);

    SolutionOrder::create([
        'order_number' => SolutionOrder::generateOrderNumber(),
        'user_id' => $customerB->id,
        'service_id' => $service->id,
        'service_name' => $service->name,
        'fulfillment_mode' => 'creative',
        'logistics_choice' => 'digital',
        'status' => 'cancelled',
        'payment_status' => 'unpaid',
        'total_amount' => 120000,
    ]);

    $catalogRes = $this->actingAs($customerA)->get(route('solution.catalog'));
    $catalogRes->assertOk();

    $servicesProp = $catalogRes->viewData('page')['props']['services'];
    $item = collect($servicesProp)->firstWhere('slug', 'foto-produk');

    expect($item)->not->toBeNull()
        ->and($item['thumbnail_image_url'])->toContain('storage/solution_thumbnails/')
        ->and($item['orders_count'])->toBe(3)
        ->and((float) $item['rating_avg'])->toBe(4.5)
        ->and($item['ratings_count'])->toBe(2);

    // Admin removes thumbnail cover image
    $this->actingAs($superadmin)->post(route('solution.admin.services.update', $service), [
        'name' => $service->name,
        'slug' => $service->slug,
        'category' => $service->category,
        'fulfillment_mode' => $service->fulfillment_mode,
        'pricing_mode' => $service->pricing_mode,
        'base_price' => $service->base_price,
        'payment_flow' => $service->payment_flow,
        'allow_cod' => false,
        'allow_pickup_delivery' => false,
        'allow_dropoff' => false,
        'require_evidence_upload' => false,
        'max_evidence_files' => 3,
        'description' => $service->description,
        'thumbnail_icon' => 'palette',
        'remove_thumbnail_image' => true,
        'custom_fields' => [],
        'is_active' => true,
    ])->assertSessionHasNoErrors();

    $service->refresh();
    expect($service->thumbnail_image)->toBeNull();
});

test('customer can submit 1-5 star rating only once after order is completed and unauthorized or invalid ratings are rejected', function () {
    $customer = User::where('email', 'userkeuangan@sirkelta.test')->first();
    $otherCustomer = User::where('email', 'userwasender@sirkelta.test')->first();
    $service = SolutionService::where('slug', 'jasa-desain-logo-bisnis')->firstOrFail();

    $order = SolutionOrder::create([
        'order_number' => SolutionOrder::generateOrderNumber(),
        'user_id' => $customer->id,
        'service_id' => $service->id,
        'service_name' => $service->name,
        'fulfillment_mode' => 'creative',
        'logistics_choice' => 'digital',
        'status' => 'in_progress',
        'payment_status' => 'paid',
        'total_amount' => 150000,
    ]);

    // 1. Cannot rate while order is still in_progress
    $this->actingAs($customer)
        ->post(route('solution.orders.rate', $order), ['rating' => 5])
        ->assertSessionHas('error');

    $order->refresh();
    expect($order->rating)->toBeNull();

    // Mark order as completed
    $order->update(['status' => 'completed', 'completed_at' => now()]);

    // 2. Other customer is forbidden from rating someone else's order
    $this->actingAs($otherCustomer)
        ->post(route('solution.orders.rate', $order), ['rating' => 1])
        ->assertForbidden();

    // 3. Invalid rating values (0 or 6) fail validation
    $this->actingAs($customer)
        ->post(route('solution.orders.rate', $order), ['rating' => 6])
        ->assertSessionHasErrors('rating');

    // 4. Valid rating 1-5 succeeds and persists with comment
    $this->actingAs($customer)
        ->post(route('solution.orders.rate', $order), [
            'rating' => 5,
            'review_comment' => 'Desain logonya keren banget dan cepat!',
        ])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    $order->refresh();
    expect($order->rating)->toBe(5)
        ->and($order->review_comment)->toBe('Desain logonya keren banget dan cepat!')
        ->and($order->rated_at)->not->toBeNull()
        ->and($order->canCustomerRate())->toBeFalse();

    // 5. Duplicate rating attempt is rejected
    $this->actingAs($customer)
        ->post(route('solution.orders.rate', $order), ['rating' => 2])
        ->assertSessionHas('error');

    $order->refresh();
    expect($order->rating)->toBe(5);
});

test('chat-first transaction lifecycle: start chat, admin sends form, customer submits inline form, pays, closes chat on complete, and rates', function () {
    Storage::fake('public');

    $superadmin = User::where('email', 'superadmin@sirkelta.test')->first();
    $customer = User::where('email', 'userkeuangan@sirkelta.test')->first();
    $service = SolutionService::where('slug', 'jasa-desain-logo-bisnis')->firstOrFail();

    // 1. Customer starts a realtime chat transaction directly from catalog
    $startRes = $this->actingAs($customer)->post(route('solution.orders.start-chat', $service->slug));
    $order = SolutionOrder::where('user_id', $customer->id)->latest()->firstOrFail();
    $startRes->assertRedirect(route('solution.orders.show', $order));
    expect($order->status)->toBe('chatting')
        ->and($order->isChatClosed())->toBeFalse();

    // When customer has exactly 1 active chat, /solution/orders redirects straight into that chat
    $this->actingAs($customer)
        ->get(route('solution.orders.index'))
        ->assertRedirect(route('solution.orders.show', $order));

    // 2. Admin sends interactive order form directly into the chat
    $this->actingAs($superadmin)
        ->post(route('solution.admin.orders.send-form', $order), [
            'note' => 'Halo kak, silakan isi form desain logo di bawah ya.',
        ])
        ->assertSessionHasNoErrors();

    $order->refresh();
    expect($order->canCustomerSubmitInlineForm())->toBeTrue()
        ->and($order->messages()->where('message_type', 'form_request')->exists())->toBeTrue();

    // 3. Customer fills and submits the inline form inside chat
    $this->actingAs($customer)
        ->post(route('solution.orders.submit-form', $order), [
            'logistics_choice' => 'digital',
            'answers' => [
                'brand_name' => 'Kopi Pagi',
                'style_brief' => 'Modern minimalis hangat',
                'source_files' => 'Lengkap + File Master Editable AI/EPS/SVG (+Rp 75.000)',
            ],
            'evidence_files' => [UploadedFile::fake()->image('ref1.jpg')],
            'customer_notes' => 'Bisa kirim preview 2 konsep ya',
        ])
        ->assertSessionHasNoErrors();

    $order->refresh();
    expect($order->status)->toBe('pending_review')
        ->and($order->form_submitted_at)->not->toBeNull()
        ->and(count($order->evidence_files ?? []))->toBe(1)
        ->and((float) $order->addons_amount)->toBe(75000.0)
        ->and((float) $order->total_amount)->toBe(225000.0)
        ->and($order->messages()->where('message_type', 'form_submitted')->exists())->toBeTrue();

    // Clicking the same service in catalog while payment is not yet settled must reuse the existing order (no new chat)
    $this->actingAs($customer)
        ->post(route('solution.orders.start-chat', $service->slug))
        ->assertRedirect(route('solution.orders.show', $order));
    expect(SolutionOrder::where('user_id', $customer->id)->count())->toBe(1);

    // 3b. Admin requests a form revision -> status becomes revision_needed and customer re-submits 1 image without duplicating
    $this->actingAs($superadmin)
        ->post(route('solution.admin.orders.send-form', $order), [
            'is_revision' => true,
            'note' => 'Tolong perjelas warna dominan & ganti foto referensi.',
        ])
        ->assertSessionHasNoErrors();

    $order->refresh();
    expect($order->status)->toBe('revision_needed')
        ->and($order->canCustomerSubmitInlineForm())->toBeTrue();

    $this->actingAs($customer)
        ->post(route('solution.orders.submit-form', $order), [
            'logistics_choice' => 'digital',
            'answers' => [
                'brand_name' => 'Kopi Pagi',
                'style_brief' => 'Modern minimalis warna cokelat emas',
                'source_files' => 'Lengkap + File Master Editable AI/EPS/SVG (+Rp 75.000)',
            ],
            'evidence_files' => [UploadedFile::fake()->image('ref2.jpg')],
            'customer_notes' => 'Sudah direvisi ya kak',
        ])
        ->assertSessionHasNoErrors();

    $order->refresh();
    expect($order->status)->toBe('pending_review')
        ->and(count($order->evidence_files ?? []))->toBe(1);

    // 4. Admin ACC -> sends payment_card to chat, customer pays & admin verifies
    $this->actingAs($superadmin)
        ->post(route('solution.admin.orders.review', $order), [
            'status' => 'approved',
            'base_price' => 150000,
            'admin_adjustment_amount' => 0,
            'shipping_fee' => 0,
        ])
        ->assertSessionHasNoErrors();

    $order->refresh();
    expect($order->messages()->where('message_type', 'payment_card')->exists())->toBeTrue()
        ->and($order->canCustomerPay())->toBeTrue();

    $this->actingAs($customer)
        ->post(route('solution.orders.pay', $order), [
            'payment_method' => 'manual_bank',
            'payment_proof' => UploadedFile::fake()->image('bukti.jpg'),
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($superadmin)
        ->post(route('solution.admin.orders.confirm-payment', $order), ['action' => 'approve'])
        ->assertSessionHasNoErrors();

    $order->refresh();
    expect($order->payment_status)->toBe('paid')
        ->and($order->canCustomerComplete())->toBeTrue();

    // 5. Customer clicks "Selesai & Tutup Chat" -> closes realtime chat & prompts rating
    $this->actingAs($customer)
        ->post(route('solution.orders.complete', $order))
        ->assertSessionHasNoErrors();

    $order->refresh();
    expect($order->status)->toBe('completed')
        ->and($order->isChatClosed())->toBeTrue()
        ->and($order->canCustomerRate())->toBeTrue()
        ->and($order->messages()->where('message_type', 'rating_prompt')->exists())->toBeTrue();

    // 6. Sending new chat message after closing is blocked with 422
    $this->actingAs($customer)
        ->postJson(route('solution.orders.messages.store', $order), ['message' => 'Tes setelah tutup'])
        ->assertStatus(422);

    // 7. Customer submits 5-star rating
    $this->actingAs($customer)
        ->post(route('solution.orders.rate', $order), [
            'rating' => 5,
            'review_comment' => 'Sangat membantu lewat live chat!',
        ])
        ->assertSessionHasNoErrors();

    expect($order->fresh()->rating)->toBe(5);
});

test('clicking same unprocessed service reuses existing chat and having multiple active orders shows chat selector', function () {
    $customer = User::where('email', 'userkeuangan@sirkelta.test')->first();
    $logoService = SolutionService::where('slug', 'jasa-desain-logo-bisnis')->firstOrFail();
    $shoesService = SolutionService::where('slug', 'shoes-care-deep-clean')->firstOrFail();

    // Clicking the same unprocessed service twice reopens the existing draft chat (no duplicate order created)
    $this->actingAs($customer)->post(route('solution.orders.start-chat', $logoService->slug));
    $firstOrder = SolutionOrder::where('user_id', $customer->id)->latest('id')->firstOrFail();

    // Catalog exposes active_order for the service so UI can prompt "Lanjutkan" vs subtle "buat pesanan baru"
    $catalogRes = $this->actingAs($customer)->get(route('solution.catalog'));
    $logoItem = collect($catalogRes->viewData('page')['props']['services'])->firstWhere('slug', $logoService->slug);
    expect($logoItem['active_order']['id'])->toBe($firstOrder->id);

    $secondClickRes = $this->actingAs($customer)->post(route('solution.orders.start-chat', $logoService->slug));
    $secondClickRes->assertRedirect(route('solution.orders.show', $firstOrder));
    expect(SolutionOrder::where('user_id', $customer->id)->count())->toBe(1);

    // Explicitly passing force_new=true creates a new order when customer chooses "atau buat pesanan baru"
    $this->actingAs($customer)->post(route('solution.orders.start-chat', $logoService->slug), ['force_new' => true]);
    expect(SolutionOrder::where('user_id', $customer->id)->count())->toBe(2);

    // Starting a chat for a second different service creates another active order -> orders index shows selector
    $this->actingAs($customer)->post(route('solution.orders.start-chat', $shoesService->slug));
    expect(SolutionOrder::where('user_id', $customer->id)->count())->toBe(3);

    $res = $this->actingAs($customer)->get(route('solution.orders.index'));
    $res->assertOk();
    $res->assertInertia(fn ($page) => $page
        ->component('Solution::Orders/Index', false)
        ->has('orders', 3)
    );
});

test('admin can define custom workflow steps per service, advance steps live, and push flexible payment bills at any stage', function () {
    $superadmin = User::where('email', 'superadmin@sirkelta.test')->first();
    $customer = User::where('email', 'userkeuangan@sirkelta.test')->first();

    $customSteps = ['Diskusi', 'Drop-off / Jemput', 'Cek & Diagnosa', 'ACC / DP', 'Perbaikan', 'Ambil / Antar', 'Selesai'];

    $this->actingAs($superadmin)->post(route('solution.admin.services.store'), [
        'name' => 'Service Laptop Custom Workflow',
        'slug' => 'service-laptop-custom',
        'category' => 'Service & Perbaikan',
        'fulfillment_mode' => 'workshop',
        'pricing_mode' => 'quote',
        'base_price' => 0,
        'payment_flow' => 'pay_after_acc',
        'allow_cod' => true,
        'allow_pickup_delivery' => true,
        'allow_dropoff' => true,
        'require_evidence_upload' => false,
        'max_evidence_files' => 3,
        'description' => 'Service laptop dengan alur custom.',
        'thumbnail_icon' => 'wrench',
        'workflow_steps' => $customSteps,
        'custom_fields' => [],
        'is_active' => true,
    ])->assertSessionHasNoErrors();

    $service = SolutionService::where('slug', 'service-laptop-custom')->firstOrFail();
    expect($service->resolvedWorkflowSteps())->toBe($customSteps);

    // Customer starts chat -> snapshots workflow_steps at index 0
    $this->actingAs($customer)->post(route('solution.orders.start-chat', $service->slug));
    $order = SolutionOrder::where('service_id', $service->id)->latest('id')->firstOrFail();
    expect($order->resolvedWorkflowSteps())->toBe($customSteps)
        ->and($order->current_step_index)->toBe(0);

    // Admin advances directly to step 2 ("Cek & Diagnosa")
    $this->actingAs($superadmin)
        ->post(route('solution.admin.orders.step', $order), [
            'step_index' => 2,
            'note' => 'Unit diterima di workshop, mulai pengecekan motherboard.',
        ])
        ->assertSessionHasNoErrors();

    $order->refresh();
    expect($order->current_step_index)->toBe(2)
        ->and($order->status)->toBe('in_progress');

    // Admin flexibly pushes a DP / diagnosis payment bill right inside chat
    $this->actingAs($superadmin)
        ->post(route('solution.admin.orders.send-bill', $order), [
            'base_price' => 250000,
            'admin_adjustment_amount' => 0,
            'shipping_fee' => 15000,
            'note' => 'DP penggantian IC power + ongkir',
        ])
        ->assertSessionHasNoErrors();

    $order->refresh();
    expect((float) $order->total_amount)->toBe(265000.0)
        ->and($order->payment_requested_at)->not->toBeNull()
        ->and($order->canCustomerPay())->toBeTrue()
        ->and($order->messages()->where('message_type', 'payment_card')->exists())->toBeTrue();

    // Admin advances to final step ("Selesai") -> closes chat & prompts rating
    $this->actingAs($superadmin)
        ->post(route('solution.admin.orders.step', $order), [
            'step_index' => count($customSteps) - 1,
        ])
        ->assertSessionHasNoErrors();

    $order->refresh();
    expect($order->status)->toBe('completed')
        ->and($order->isChatClosed())->toBeTrue()
        ->and($order->current_step_index)->toBe(count($customSteps))
        ->and($order->messages()->where('message_type', 'rating_prompt')->exists())->toBeTrue();
});

test('admin orders index shows actual latest human chat message with sender and supports smart search and sorting', function () {
    $superadmin = User::where('email', 'superadmin@sirkelta.test')->first();
    $customerA = User::where('email', 'userkeuangan@sirkelta.test')->first();
    $customerB = User::where('email', 'userwasender@sirkelta.test')->first();
    $logoService = SolutionService::where('slug', 'jasa-desain-logo-bisnis')->firstOrFail();
    $shoesService = SolutionService::where('slug', 'shoes-care-deep-clean')->firstOrFail();

    $this->actingAs($customerA)->post(route('solution.orders.start-chat', $logoService->slug));
    $orderA = SolutionOrder::where('user_id', $customerA->id)->latest('id')->firstOrFail();

    $this->actingAs($customerB)->post(route('solution.orders.start-chat', $shoesService->slug));
    $orderB = SolutionOrder::where('user_id', $customerB->id)->latest('id')->firstOrFail();

    // Customer A sends a real chat message (must appear instead of initial system message)
    $this->actingAs($customerA)
        ->postJson(route('solution.orders.messages.store', $orderA), [
            'message' => 'Halo kak, saya butuh logo untuk coffee shop',
        ])
        ->assertOk();

    // Admin fetches orders index -> must show Customer A's actual message & sender name
    $indexRes = $this->actingAs($superadmin)->get(route('solution.admin.orders.index'));
    $indexRes->assertOk();
    $items = collect($indexRes->viewData('page')['props']['orders']['data']);
    $itemA = $items->firstWhere('id', $orderA->id);

    expect($itemA)->not->toBeNull()
        ->and($itemA['last_message_preview'])->toBe('Halo kak, saya butuh logo untuk coffee shop')
        ->and($itemA['last_message_sender'])->toBe($customerA->name)
        ->and($itemA['last_message_sender_role'])->toBe('customer');

    // Smart search by order number returns only matching order
    $searchByNum = $this->actingAs($superadmin)->get(route('solution.admin.orders.index', ['q' => $orderB->order_number]));
    $searchByNum->assertOk();
    $found = collect($searchByNum->viewData('page')['props']['orders']['data']);
    expect($found)->toHaveCount(1)
        ->and($found->first()['id'])->toBe($orderB->id);

    // Smart search by service name + waiting_admin sort works cleanly
    $searchByService = $this->actingAs($superadmin)->get(route('solution.admin.orders.index', [
        'q' => 'Logo',
        'sort' => 'waiting_admin',
    ]));
    $searchByService->assertOk();
    $foundLogo = collect($searchByService->viewData('page')['props']['orders']['data']);
    expect($foundLogo)->toHaveCount(1)
        ->and($foundLogo->first()['id'])->toBe($orderA->id);
});
