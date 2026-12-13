<?php

namespace Modules\Solution\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\WebsiteSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Solution\Models\SolutionOrder;
use Modules\Solution\Models\SolutionOrderMessage;
use Modules\Solution\Models\SolutionService;
use Modules\Solution\Services\SolutionSettingsService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CustomerOrderController extends Controller
{
    public function __construct(public SolutionSettingsService $settingsService) {}

    /**
     * Public shareable short link (/s/{slug}):
     * - Authenticated & verified user -> continues existing open chat for this service, or creates a new chat-first order immediately.
     * - Authenticated but unverified -> stores short link as intended URL and redirects to verification notice.
     * - Guest -> stores short link as intended URL & shows a clean service entry gate (Login vs Register).
     */
    public function publicOrderLink(Request $request, SolutionService $service): Response|RedirectResponse
    {
        abort_unless($service->is_active, 404);

        $shortUrl = route('solution.public.order', $service->slug);
        $user = $request->user();

        if ($user) {
            if (! $user->hasVerifiedEmail()) {
                $request->session()->put('url.intended', $shortUrl);
                $request->session()->put('intended_solution_service', [
                    'name' => $service->name,
                    'slug' => $service->slug,
                    'category' => $service->category,
                ]);

                return redirect()->route('verification.notice');
            }

            $result = $this->findOrCreateChatOrder($user->id, $service, false);

            return redirect()
                ->route('solution.orders.show', $result['order'])
                ->with(
                    'success',
                    $result['created']
                        ? 'Ruang chat realtime dibuka! Silakan mulai berdiskusi dengan Admin.'
                        : "Melanjutkan ruang chat aktif untuk layanan \"{$service->name}\"."
                );
        }

        $request->session()->put('url.intended', $shortUrl);
        $request->session()->put('intended_solution_service', [
            'name' => $service->name,
            'slug' => $service->slug,
            'category' => $service->category,
        ]);

        $ordersCount = $service->orders()->where('status', '!=', 'cancelled')->count();
        $ratingsCount = $service->orders()->whereNotNull('rating')->count();
        $ratingAvg = $ratingsCount > 0 ? round((float) $service->orders()->whereNotNull('rating')->avg('rating'), 1) : null;

        return Inertia::render('Solution::Public/ShortLinkEntry', [
            'service' => [
                'id' => $service->id,
                'name' => $service->name,
                'slug' => $service->slug,
                'category' => $service->category,
                'description' => $service->description,
                'pricing_mode' => $service->pricing_mode,
                'base_price' => (float) $service->base_price,
                'thumbnail_icon' => $service->thumbnail_icon,
                'thumbnail_image_url' => $service->thumbnail_image ? asset($service->thumbnail_image) : null,
                'orders_count' => $ordersCount,
                'ratings_count' => $ratingsCount,
                'rating_avg' => $ratingAvg,
            ],
            'shortUrl' => $shortUrl,
        ]);
    }

    /**
     * Display Sirkelta Solution service & digital product catalog (clean, minimal: title & price range).
     */
    public function catalog(Request $request): Response
    {
        $user = $request->user();

        $activeOrdersByService = SolutionOrder::where('user_id', $user->id)
            ->whereNull('chat_closed_at')
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->latest('id')
            ->get()
            ->unique('service_id')
            ->keyBy('service_id');

        $services = SolutionService::where('is_active', true)
            ->withCount([
                'orders as orders_count' => fn ($q) => $q->where('status', '!=', 'cancelled'),
                'orders as ratings_count' => fn ($q) => $q->whereNotNull('rating'),
            ])
            ->withAvg([
                'orders as rating_avg' => fn ($q) => $q->whereNotNull('rating'),
            ], 'rating')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function (SolutionService $s) use ($activeOrdersByService): array {
                $minPrice = (float) $s->base_price;
                $maxPrice = $minPrice;

                if ($s->pricing_mode === 'fixed') {
                    foreach ($s->custom_fields ?? [] as $field) {
                        $type = (string) ($field['type'] ?? '');
                        $options = is_array($field['options'] ?? null) ? $field['options'] : [];

                        if ($type === 'select' && count($options) > 0) {
                            $deltas = array_map(fn ($o) => max(0.0, (float) ($o['price_delta'] ?? 0)), $options);
                            $maxPrice += max($deltas);
                        } elseif ($type === 'checkbox' && count($options) > 0) {
                            foreach ($options as $o) {
                                $maxPrice += max(0.0, (float) ($o['price_delta'] ?? 0));
                            }
                        }
                    }
                }

                $activeOrder = $activeOrdersByService->get($s->id);

                return [
                    'id' => $s->id,
                    'name' => $s->name,
                    'slug' => $s->slug,
                    'category' => $s->category,
                    'pricing_mode' => $s->pricing_mode,
                    'min_price' => $minPrice,
                    'max_price' => $maxPrice,
                    'thumbnail_icon' => $s->thumbnail_icon,
                    'thumbnail_image_url' => $s->thumbnail_image ? asset($s->thumbnail_image) : null,
                    'orders_count' => (int) ($s->orders_count ?? 0),
                    'rating_avg' => $s->rating_avg !== null ? round((float) $s->rating_avg, 1) : null,
                    'ratings_count' => (int) ($s->ratings_count ?? 0),
                    'active_order' => $activeOrder ? [
                        'id' => $activeOrder->id,
                        'order_number' => $activeOrder->order_number,
                        'status' => $activeOrder->status,
                        'payment_status' => $activeOrder->payment_status,
                    ] : null,
                    'public_order_url' => route('solution.public.order', $s->slug),
                ];
            });

        $activeOrdersCount = SolutionOrder::where('user_id', $user->id)
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->count();

        $unreadChatCount = SolutionOrderMessage::whereHas('order', fn ($q) => $q->where('user_id', $user->id))
            ->where('sender_role', 'admin')
            ->where('is_read', false)
            ->count();

        return Inertia::render('Solution::Catalog/Index', [
            'services' => $services,
            'activeOrdersCount' => $activeOrdersCount,
            'unreadChatCount' => $unreadChatCount,
            'isManager' => $user->hasAnyRole(['superadmin', 'admin_solution']),
        ]);
    }

    /**
     * Show dynamic order creation form for a selected service.
     */
    public function createOrder(Request $request, SolutionService $service): Response
    {
        abort_unless($service->is_active || $request->user()->hasAnyRole(['superadmin', 'admin_solution']), 404);

        return Inertia::render('Solution::Orders/Create', [
            'service' => [
                'id' => $service->id,
                'name' => $service->name,
                'slug' => $service->slug,
                'category' => $service->category,
                'fulfillment_mode' => $service->fulfillment_mode,
                'pricing_mode' => $service->pricing_mode,
                'base_price' => (float) $service->base_price,
                'payment_flow' => $service->payment_flow,
                'allow_cod' => $service->allow_cod,
                'allow_pickup_delivery' => $service->allow_pickup_delivery,
                'allow_dropoff' => $service->allow_dropoff,
                'require_evidence_upload' => $service->require_evidence_upload,
                'max_evidence_files' => $service->max_evidence_files,
                'description' => $service->description,
                'thumbnail_icon' => $service->thumbnail_icon,
                'custom_fields' => $service->custom_fields ?? [],
            ],
            'settings' => $this->settingsService->getSettings(false),
        ]);
    }

    /**
     * Live shipping fee & road distance estimation via OSRM / OpenStreetMap coordinates.
     */
    public function estimateShipping(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'fulfillment_mode' => ['required', 'string', 'in:workshop,onsite,point_to_point,creative,digital_instant'],
            'logistics_choice' => ['required', 'string', 'in:dropoff,pickup_delivery,onsite,point_to_point,digital'],
            'pickup_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'pickup_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'dropoff_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'dropoff_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'subtotal_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $choice = $validated['logistics_choice'];
        if (in_array($choice, ['dropoff', 'digital'], true)) {
            return response()->json([
                'distance_km' => 0,
                'shipping_fee' => 0,
                'within_limit' => true,
                'max_km' => 0,
                'source' => 'none',
            ]);
        }

        $settings = $this->settingsService->getSettings(false);
        $subtotal = (float) ($validated['subtotal_amount'] ?? 0);

        if ($validated['fulfillment_mode'] === 'point_to_point') {
            if (! isset($validated['pickup_lat'], $validated['pickup_lng'], $validated['dropoff_lat'], $validated['dropoff_lng'])) {
                return response()->json(['message' => 'Titik jemput dan titik tujuan wajib dipilih di peta.'], 422);
            }

            $calc = $this->settingsService->calculateShipping(
                (float) $validated['pickup_lat'],
                (float) $validated['pickup_lng'],
                (float) $validated['dropoff_lat'],
                (float) $validated['dropoff_lng'],
                'point_to_point',
                $subtotal
            );
        } else {
            if (! isset($validated['pickup_lat'], $validated['pickup_lng'])) {
                return response()->json(['message' => 'Titik lokasi Anda wajib dipilih di peta.'], 422);
            }

            $calc = $this->settingsService->calculateShipping(
                (float) $settings['workshop_lat'],
                (float) $settings['workshop_lng'],
                (float) $validated['pickup_lat'],
                (float) $validated['pickup_lng'],
                $choice,
                $subtotal
            );
        }

        return response()->json($calc);
    }

    /**
     * Store a newly submitted customer service/digital order.
     */
    public function storeOrder(Request $request, SolutionService $service): RedirectResponse
    {
        abort_unless($service->is_active, 404);

        $mode = $service->fulfillment_mode;
        $allowedLogistics = match ($mode) {
            'workshop' => array_values(array_filter([
                $service->allow_dropoff ? 'dropoff' : null,
                $service->allow_pickup_delivery ? 'pickup_delivery' : null,
            ])) ?: ['dropoff'],
            'onsite' => ['onsite'],
            'point_to_point' => ['point_to_point'],
            default => ['digital'],
        };

        $maxFiles = max(1, (int) $service->max_evidence_files);

        $rules = [
            'logistics_choice' => ['required', 'string', 'in:'.implode(',', $allowedLogistics)],
            'customer_phone' => [in_array($mode, ['workshop', 'onsite', 'point_to_point'], true) ? 'required' : 'nullable', 'string', 'max:40'],
            'customer_notes' => ['nullable', 'string', 'max:2000'],
            'answers' => ['nullable', 'array'],
            'pickup_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'pickup_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'pickup_address' => ['nullable', 'string', 'max:500'],
            'dropoff_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'dropoff_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'dropoff_address' => ['nullable', 'string', 'max:500'],
            'evidence_files' => [$service->require_evidence_upload ? 'required' : 'nullable', 'array', "max:{$maxFiles}"],
            'evidence_files.*' => ['file', 'mimes:jpg,jpeg,png,webp,mp4,mov,webm', 'max:20480'],
        ];

        $validated = $request->validate($rules, [
            'customer_phone.required' => 'Nomor WhatsApp aktif wajib diisi untuk koordinasi layanan.',
            'evidence_files.required' => 'Mohon unggah minimal 1 foto atau video bukti kondisi awal.',
            'evidence_files.*.mimes' => 'Format bukti harus berupa gambar (JPG, PNG, WEBP) atau video (MP4, MOV, WEBM).',
            'evidence_files.*.max' => 'Ukuran setiap file bukti maksimal 20 MB.',
        ]);

        // Process & validate dynamic custom fields server-side
        $rawAnswers = $request->input('answers', []);
        $normalizedAnswers = [];
        $allSummaryLines = [];
        $addonsAmount = 0.0;

        foreach ($service->custom_fields ?? [] as $field) {
            $key = (string) ($field['key'] ?? '');
            if ($key === '') {
                continue;
            }

            $label = (string) ($field['label'] ?? $key);
            $type = (string) ($field['type'] ?? 'text');
            $isRequired = (bool) ($field['required'] ?? false);
            $val = $rawAnswers[$key] ?? null;

            $isEmpty = $val === null || $val === '' || (is_array($val) && count($val) === 0);
            if ($isRequired && $isEmpty) {
                return back()->withErrors(["answers.{$key}" => "Kolom \"{$label}\" wajib diisi."])->withInput();
            }

            if ($isEmpty) {
                $allSummaryLines[] = [
                    'key' => $key,
                    'label' => $label,
                    'value' => '-',
                    'is_empty' => true,
                ];

                continue;
            }

            $fieldDelta = 0.0;
            $options = is_array($field['options'] ?? null) ? $field['options'] : [];

            if ($type === 'select' && is_string($val)) {
                foreach ($options as $opt) {
                    if (($opt['label'] ?? '') === $val) {
                        $fieldDelta += (float) ($opt['price_delta'] ?? 0);
                        break;
                    }
                }
            } elseif ($type === 'checkbox' && is_array($val)) {
                foreach ($options as $opt) {
                    if (in_array($opt['label'] ?? '', $val, true)) {
                        $fieldDelta += (float) ($opt['price_delta'] ?? 0);
                    }
                }
            }

            $addonsAmount += $fieldDelta;
            $normalizedAnswers[] = [
                'key' => $key,
                'label' => $label,
                'type' => $type,
                'value' => $val,
                'price_delta' => $fieldDelta,
            ];

            $allSummaryLines[] = [
                'key' => $key,
                'label' => $label,
                'value' => is_array($val) ? implode(', ', $val) : (string) $val,
                'is_empty' => false,
            ];
        }

        // Validate coordinates & compute server-authoritative shipping fee
        $logisticsChoice = $validated['logistics_choice'];
        $basePrice = $service->pricing_mode === 'fixed' ? (float) $service->base_price : 0.0;
        $subtotal = $basePrice + $addonsAmount;
        $distanceKm = 0.0;
        $shippingFee = 0.0;
        $settings = $this->settingsService->getSettings(false);

        if (in_array($logisticsChoice, ['pickup_delivery', 'onsite'], true)) {
            if (! isset($validated['pickup_lat'], $validated['pickup_lng']) || empty(trim((string) ($validated['pickup_address'] ?? '')))) {
                return back()->withErrors(['pickup_address' => 'Silakan pilih titik lokasi pada peta dan lengkapi detail alamat.'])->withInput();
            }

            $calc = $this->settingsService->calculateShipping(
                (float) $settings['workshop_lat'],
                (float) $settings['workshop_lng'],
                (float) $validated['pickup_lat'],
                (float) $validated['pickup_lng'],
                $logisticsChoice,
                $subtotal
            );

            if (! $calc['within_limit']) {
                return back()->withErrors([
                    'pickup_address' => "Jarak lokasi ({$calc['distance_km']} km) melebihi batas jangkauan maksimal layanan ({$calc['max_km']} km).",
                ])->withInput();
            }

            $distanceKm = $calc['distance_km'];
            $shippingFee = $calc['shipping_fee'];
        } elseif ($logisticsChoice === 'point_to_point') {
            if (
                ! isset($validated['pickup_lat'], $validated['pickup_lng'], $validated['dropoff_lat'], $validated['dropoff_lng'])
                || empty(trim((string) ($validated['pickup_address'] ?? '')))
                || empty(trim((string) ($validated['dropoff_address'] ?? '')))
            ) {
                return back()->withErrors(['pickup_address' => 'Silakan pilih titik jemput & titik tujuan di peta beserta detail alamatnya.'])->withInput();
            }

            $calc = $this->settingsService->calculateShipping(
                (float) $validated['pickup_lat'],
                (float) $validated['pickup_lng'],
                (float) $validated['dropoff_lat'],
                (float) $validated['dropoff_lng'],
                'point_to_point',
                $subtotal
            );

            if (! $calc['within_limit']) {
                return back()->withErrors([
                    'dropoff_address' => "Jarak pengantaran ({$calc['distance_km']} km) melebihi batas maksimal ({$calc['max_km']} km).",
                ])->withInput();
            }

            $distanceKm = $calc['distance_km'];
            $shippingFee = $calc['shipping_fee'];
        }

        // Upload initial evidence photos / videos
        $storedEvidence = [];
        if ($request->hasFile('evidence_files')) {
            foreach ($request->file('evidence_files') as $file) {
                $mime = (string) $file->getMimeType();
                $mediaType = str_starts_with($mime, 'video/') ? 'video' : 'image';
                $path = $file->store('solution_evidence', 'public');
                $storedEvidence[] = [
                    'path' => 'storage/'.$path,
                    'type' => $mediaType,
                    'original_name' => $file->getClientOriginalName(),
                ];
            }
        }

        $totalAmount = $subtotal + $shippingFee;

        // Instant digital or upfront fixed services can auto-approve for immediate payment
        $isAutoApproved = $service->pricing_mode === 'fixed' && $service->payment_flow === 'pay_upfront';
        $initialStatus = $isAutoApproved ? 'approved' : 'pending_review';
        $initialPaymentStatus = ($isAutoApproved && $totalAmount <= 0) ? 'paid' : 'unpaid';

        if ($initialPaymentStatus === 'paid' && $mode === 'digital_instant') {
            $initialStatus = 'completed';
        }

        $order = SolutionOrder::create([
            'order_number' => SolutionOrder::generateOrderNumber(),
            'user_id' => $request->user()->id,
            'service_id' => $service->id,
            'service_name' => $service->name,
            'fulfillment_mode' => $mode,
            'workflow_steps' => $service->resolvedWorkflowSteps(),
            'current_step_index' => $initialStatus === 'completed' ? count($service->resolvedWorkflowSteps()) : 0,
            'logistics_choice' => $logisticsChoice,
            'pricing_mode' => $service->pricing_mode,
            'payment_flow' => $service->payment_flow,
            'status' => $initialStatus,
            'payment_status' => $initialPaymentStatus,
            'paid_at' => $initialPaymentStatus === 'paid' ? now() : null,
            'customer_phone' => $validated['customer_phone'] ?? null,
            'customer_notes' => $validated['customer_notes'] ?? null,
            'form_answers' => $normalizedAnswers,
            'evidence_files' => $storedEvidence,
            'pickup_lat' => $validated['pickup_lat'] ?? null,
            'pickup_lng' => $validated['pickup_lng'] ?? null,
            'pickup_address' => $validated['pickup_address'] ?? null,
            'dropoff_lat' => $validated['dropoff_lat'] ?? null,
            'dropoff_lng' => $validated['dropoff_lng'] ?? null,
            'dropoff_address' => $validated['dropoff_address'] ?? null,
            'distance_km' => $distanceKm,
            'base_price' => $basePrice,
            'addons_amount' => $addonsAmount,
            'admin_adjustment_amount' => 0,
            'shipping_fee' => $shippingFee,
            'total_amount' => $totalAmount,
            'approved_at' => $isAutoApproved ? now() : null,
            'completed_at' => $initialStatus === 'completed' ? now() : null,
        ]);

        SolutionOrderMessage::create([
            'order_id' => $order->id,
            'sender_id' => null,
            'sender_role' => 'system',
            'message' => $isAutoApproved
                ? "Pesanan {$order->order_number} dibuat. Silakan selesaikan pembayaran untuk mengakses layanan/produk Anda."
                : "Pesanan {$order->order_number} berhasil diajukan dan sedang menunggu pemeriksaan (ACC) dari tim Admin. Anda dapat berdiskusi langsung melalui ruang chat ini.",
            'is_read' => true,
        ]);

        return redirect()
            ->route('solution.orders.show', $order)
            ->with('success', 'Pesanan berhasil dibuat! Pantau status & percakapan Anda di halaman ini.');
    }

    /**
     * Start a new chat-first transaction session immediately for a selected service
     * (reuses an existing open order for the same service unless force_new is explicitly requested).
     */
    public function startChatOrder(Request $request, SolutionService $service): RedirectResponse
    {
        abort_unless($service->is_active, 404);

        $result = $this->findOrCreateChatOrder(
            $request->user()->id,
            $service,
            $request->boolean('force_new')
        );

        if (! $result['created']) {
            return redirect()->route('solution.orders.show', $result['order']);
        }

        return redirect()
            ->route('solution.orders.show', $result['order'])
            ->with('success', 'Ruang chat realtime dibuka! Silakan mulai berdiskusi dengan Admin.');
    }

    /**
     * Find an existing open chat order for this user & service, or create a fresh chat-first order.
     *
     * @return array{order: SolutionOrder, created: bool}
     */
    protected function findOrCreateChatOrder(int $userId, SolutionService $service, bool $forceNew = false): array
    {
        if (! $forceNew) {
            $existingOpenOrder = SolutionOrder::where('user_id', $userId)
                ->where('service_id', $service->id)
                ->whereNull('chat_closed_at')
                ->whereNotIn('status', ['completed', 'cancelled'])
                ->latest('id')
                ->first();

            if ($existingOpenOrder) {
                return [
                    'order' => $existingOpenOrder,
                    'created' => false,
                ];
            }
        }

        $mode = $service->fulfillment_mode;
        $defaultLogistics = match ($mode) {
            'workshop' => $service->allow_pickup_delivery ? 'pickup_delivery' : 'dropoff',
            'onsite' => 'onsite',
            'point_to_point' => 'point_to_point',
            default => 'digital',
        };

        $basePrice = $service->pricing_mode === 'fixed' ? (float) $service->base_price : 0.0;

        $order = SolutionOrder::create([
            'order_number' => SolutionOrder::generateOrderNumber(),
            'user_id' => $userId,
            'service_id' => $service->id,
            'service_name' => $service->name,
            'fulfillment_mode' => $mode,
            'workflow_steps' => $service->resolvedWorkflowSteps(),
            'current_step_index' => 0,
            'logistics_choice' => $defaultLogistics,
            'pricing_mode' => $service->pricing_mode,
            'payment_flow' => $service->payment_flow,
            'status' => 'chatting',
            'payment_status' => 'unpaid',
            'base_price' => $basePrice,
            'addons_amount' => 0,
            'admin_adjustment_amount' => 0,
            'shipping_fee' => 0,
            'total_amount' => $basePrice,
        ]);

        SolutionOrderMessage::create([
            'order_id' => $order->id,
            'sender_id' => null,
            'sender_role' => 'system',
            'message_type' => 'system',
            'message' => "Sesi transaksi {$order->order_number} untuk layanan \"{$service->name}\" dibuka. Silakan sapa Admin dan ceritakan kebutuhan Anda — Admin akan membalas dan mengirimkan form pemesanan langsung di chat ini.",
            'is_read' => true,
        ]);

        return [
            'order' => $order,
            'created' => true,
        ];
    }

    /**
     * Submit the interactive order form directly from inside the realtime chat.
     */
    public function submitChatForm(Request $request, SolutionOrder $order): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        if ($order->isChatClosed()) {
            return back()->with('error', 'Ruang chat pesanan ini sudah ditutup.');
        }

        $order->loadMissing('service');
        $service = $order->service;
        abort_unless($service !== null, 404);

        $mode = $service->fulfillment_mode;
        $allowedLogistics = match ($mode) {
            'workshop' => array_values(array_filter([
                $service->allow_dropoff ? 'dropoff' : null,
                $service->allow_pickup_delivery ? 'pickup_delivery' : null,
            ])) ?: ['dropoff'],
            'onsite' => ['onsite'],
            'point_to_point' => ['point_to_point'],
            default => ['digital'],
        };

        $maxFiles = max(1, (int) $service->max_evidence_files);
        $hasExistingEvidence = is_array($order->evidence_files) && count($order->evidence_files) > 0;

        $validated = $request->validate([
            'logistics_choice' => ['required', 'string', 'in:'.implode(',', $allowedLogistics)],
            'customer_phone' => [in_array($mode, ['workshop', 'onsite', 'point_to_point'], true) ? 'required' : 'nullable', 'string', 'max:40'],
            'customer_notes' => ['nullable', 'string', 'max:2000'],
            'answers' => ['nullable', 'array'],
            'pickup_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'pickup_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'pickup_address' => ['nullable', 'string', 'max:500'],
            'dropoff_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'dropoff_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'dropoff_address' => ['nullable', 'string', 'max:500'],
            'evidence_files' => [($service->require_evidence_upload && ! $hasExistingEvidence) ? 'required' : 'nullable', 'array', "max:{$maxFiles}"],
            'evidence_files.*' => ['file', 'mimes:jpg,jpeg,png,webp,mp4,mov,webm', 'max:20480'],
        ], [
            'customer_phone.required' => 'Nomor WhatsApp aktif wajib diisi untuk koordinasi layanan.',
            'evidence_files.required' => 'Mohon unggah minimal 1 foto atau video bukti kondisi awal.',
        ]);

        $rawAnswers = $request->input('answers', []);
        $normalizedAnswers = [];
        $allSummaryLines = [];
        $addonsAmount = 0.0;

        foreach ($service->custom_fields ?? [] as $field) {
            $key = (string) ($field['key'] ?? '');
            if ($key === '') {
                continue;
            }

            $label = (string) ($field['label'] ?? $key);
            $type = (string) ($field['type'] ?? 'text');
            $isRequired = (bool) ($field['required'] ?? false);
            $val = $rawAnswers[$key] ?? null;

            $isEmpty = $val === null || $val === '' || (is_array($val) && count($val) === 0);
            if ($isRequired && $isEmpty) {
                return back()->withErrors(["answers.{$key}" => "Kolom \"{$label}\" wajib diisi."])->withInput();
            }

            if ($isEmpty) {
                $allSummaryLines[] = [
                    'key' => $key,
                    'label' => $label,
                    'value' => '-',
                    'is_empty' => true,
                ];

                continue;
            }

            $fieldDelta = 0.0;
            $options = is_array($field['options'] ?? null) ? $field['options'] : [];

            if ($type === 'select' && is_string($val)) {
                foreach ($options as $opt) {
                    if (($opt['label'] ?? '') === $val) {
                        $fieldDelta += (float) ($opt['price_delta'] ?? 0);
                        break;
                    }
                }
            } elseif ($type === 'checkbox' && is_array($val)) {
                foreach ($options as $opt) {
                    if (in_array($opt['label'] ?? '', $val, true)) {
                        $fieldDelta += (float) ($opt['price_delta'] ?? 0);
                    }
                }
            }

            $addonsAmount += $fieldDelta;
            $normalizedAnswers[] = [
                'key' => $key,
                'label' => $label,
                'type' => $type,
                'value' => $val,
                'price_delta' => $fieldDelta,
            ];

            $allSummaryLines[] = [
                'key' => $key,
                'label' => $label,
                'value' => is_array($val) ? implode(', ', $val) : (string) $val,
                'is_empty' => false,
            ];
        }

        $logisticsChoice = $validated['logistics_choice'];
        $basePrice = $service->pricing_mode === 'fixed' ? (float) $service->base_price : (float) $order->base_price;
        $subtotal = $basePrice + $addonsAmount;
        $distanceKm = 0.0;
        $shippingFee = 0.0;
        $settings = $this->settingsService->getSettings(false);

        if (in_array($logisticsChoice, ['pickup_delivery', 'onsite'], true)) {
            if (! isset($validated['pickup_lat'], $validated['pickup_lng']) || empty(trim((string) ($validated['pickup_address'] ?? '')))) {
                return back()->withErrors(['pickup_address' => 'Silakan pilih titik lokasi pada peta dan lengkapi detail alamat.'])->withInput();
            }

            $calc = $this->settingsService->calculateShipping(
                (float) $settings['workshop_lat'],
                (float) $settings['workshop_lng'],
                (float) $validated['pickup_lat'],
                (float) $validated['pickup_lng'],
                $logisticsChoice,
                $subtotal
            );

            if (! $calc['within_limit']) {
                return back()->withErrors([
                    'pickup_address' => "Jarak lokasi ({$calc['distance_km']} km) melebihi batas jangkauan maksimal layanan ({$calc['max_km']} km).",
                ])->withInput();
            }

            $distanceKm = $calc['distance_km'];
            $shippingFee = $calc['shipping_fee'];
        } elseif ($logisticsChoice === 'point_to_point') {
            if (
                ! isset($validated['pickup_lat'], $validated['pickup_lng'], $validated['dropoff_lat'], $validated['dropoff_lng'])
                || empty(trim((string) ($validated['pickup_address'] ?? '')))
                || empty(trim((string) ($validated['dropoff_address'] ?? '')))
            ) {
                return back()->withErrors(['pickup_address' => 'Silakan pilih titik jemput & titik tujuan di peta beserta detail alamatnya.'])->withInput();
            }

            $calc = $this->settingsService->calculateShipping(
                (float) $validated['pickup_lat'],
                (float) $validated['pickup_lng'],
                (float) $validated['dropoff_lat'],
                (float) $validated['dropoff_lng'],
                'point_to_point',
                $subtotal
            );

            if (! $calc['within_limit']) {
                return back()->withErrors([
                    'dropoff_address' => "Jarak pengantaran ({$calc['distance_km']} km) melebihi batas maksimal ({$calc['max_km']} km).",
                ])->withInput();
            }

            $distanceKm = $calc['distance_km'];
            $shippingFee = $calc['shipping_fee'];
        }

        $storedEvidence = is_array($order->evidence_files) ? $order->evidence_files : [];
        if ($request->hasFile('evidence_files')) {
            $storedEvidence = [];
            foreach ($request->file('evidence_files') as $file) {
                $mime = (string) $file->getMimeType();
                $mediaType = str_starts_with($mime, 'video/') ? 'video' : 'image';
                $path = $file->store('solution_evidence', 'public');
                $storedEvidence[] = [
                    'path' => 'storage/'.$path,
                    'type' => $mediaType,
                    'original_name' => $file->getClientOriginalName(),
                ];
            }
        }

        $totalAmount = max(0.0, $subtotal + (float) $order->admin_adjustment_amount + $shippingFee);
        $nextStatus = $order->status;
        $isAutoApproved = $service->pricing_mode === 'fixed' && $service->payment_flow === 'pay_upfront';

        if (in_array($order->status, ['chatting', 'revision_needed'], true)) {
            $nextStatus = $isAutoApproved ? 'approved' : 'pending_review';
        }

        $order->update([
            'logistics_choice' => $logisticsChoice,
            'status' => $nextStatus,
            'customer_phone' => $validated['customer_phone'] ?? $order->customer_phone,
            'customer_notes' => $validated['customer_notes'] ?? $order->customer_notes,
            'form_answers' => $normalizedAnswers,
            'evidence_files' => $storedEvidence,
            'pickup_lat' => $validated['pickup_lat'] ?? $order->pickup_lat,
            'pickup_lng' => $validated['pickup_lng'] ?? $order->pickup_lng,
            'pickup_address' => $validated['pickup_address'] ?? $order->pickup_address,
            'dropoff_lat' => $validated['dropoff_lat'] ?? $order->dropoff_lat,
            'dropoff_lng' => $validated['dropoff_lng'] ?? $order->dropoff_lng,
            'dropoff_address' => $validated['dropoff_address'] ?? $order->dropoff_address,
            'distance_km' => $distanceKm,
            'base_price' => $basePrice,
            'addons_amount' => $addonsAmount,
            'shipping_fee' => $shippingFee,
            'total_amount' => $totalAmount,
            'approved_at' => $isAutoApproved ? ($order->approved_at ?? now()) : $order->approved_at,
            'form_submitted_at' => now(),
        ]);

        $logisticsLabels = [
            'pickup_delivery' => 'Jemput & Antar Kurir',
            'dropoff' => 'Antar Sendiri (Drop-off)',
            'onsite' => 'Kunjungan ke Lokasi',
            'point_to_point' => 'Kurir Titik A ke Titik B',
            'digital' => 'Layanan Digital / Online',
        ];

        $evidencePayload = array_map(fn (array $f) => [
            'url' => asset($f['path']),
            'type' => $f['type'] ?? 'image',
            'original_name' => $f['original_name'] ?? 'Bukti',
        ], $storedEvidence);

        SolutionOrderMessage::create([
            'order_id' => $order->id,
            'sender_id' => $request->user()->id,
            'sender_role' => 'customer',
            'message_type' => 'form_submitted',
            'message' => 'Form pemesanan telah diisi dan dikirim. Menunggu pemeriksaan & konfirmasi Admin.',
            'metadata' => [
                'fulfillment_mode' => $mode,
                'base_price' => $basePrice,
                'addons_amount' => $addonsAmount,
                'shipping_fee' => $shippingFee,
                'total_amount' => $totalAmount,
                'logistics_choice' => $logisticsChoice,
                'logistics_label' => $logisticsLabels[$logisticsChoice] ?? $logisticsChoice,
                'customer_phone' => $order->customer_phone ?: '-',
                'pickup_address' => $order->pickup_address ?: '-',
                'pickup_lat' => $order->pickup_lat,
                'pickup_lng' => $order->pickup_lng,
                'dropoff_address' => $order->dropoff_address ?: '-',
                'distance_km' => (float) $order->distance_km,
                'summary_lines' => $allSummaryLines,
                'customer_notes' => $order->customer_notes ?: '-',
                'evidence_files' => $evidencePayload,
            ],
            'is_read' => false,
        ]);

        return back()->with('success', 'Form pesanan berhasil dikirim ke Admin! Silakan tunggu konfirmasi di chat ini.');
    }

    /**
     * Customer clicks "Selesai" to finish the order and close the realtime chat.
     */
    public function completeOrder(Request $request, SolutionOrder $order): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        if (! $order->canCustomerComplete()) {
            return back()->with('error', 'Pesanan belum dapat diselesaikan. Pastikan pembayaran sudah lunas/COD dan pesanan sedang diproses atau siap.');
        }

        $order->update([
            'status' => 'completed',
            'current_step_index' => count($order->resolvedWorkflowSteps()),
            'completed_at' => $order->completed_at ?? now(),
            'chat_closed_at' => now(),
        ]);

        SolutionOrderMessage::create([
            'order_id' => $order->id,
            'sender_id' => null,
            'sender_role' => 'system',
            'message_type' => 'rating_prompt',
            'message' => 'Pelanggan telah menyelesaikan pesanan dan menutup ruang chat realtime. Terima kasih! Silakan berikan penilaian bintang 1–5.',
            'is_read' => false,
        ]);

        return back()->with('success', 'Pesanan ditandai selesai dan chat realtime telah ditutup. Silakan berikan rating bintang Anda!');
    }

    /**
     * List all orders belonging to the authenticated customer (auto-opens chat when exactly 1 active chat exists).
     */
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        $orderModels = SolutionOrder::where('user_id', $user->id)
            ->with(['service:id,category', 'latestHumanMessage.sender:id,name', 'latestMessage.sender:id,name'])
            ->withCount([
                'messages as unread_messages_count' => fn ($q) => $q->where('sender_role', 'admin')->where('is_read', false),
            ])
            ->withMax('messages as last_chat_at', 'created_at')
            ->orderByRaw('CASE WHEN unread_messages_count > 0 THEN 0 ELSE 1 END')
            ->orderByDesc('last_chat_at')
            ->latest('updated_at')
            ->get();

        $activeChats = $orderModels->filter(fn (SolutionOrder $o) => ! $o->isChatClosed())->values();

        if (! $request->boolean('list') && $activeChats->count() === 1) {
            return redirect()->route('solution.orders.show', $activeChats->first());
        }

        $orders = $orderModels->map(function (SolutionOrder $o): array {
            $lastMsg = $o->latestHumanMessage ?? $o->latestMessage;
            $lastSenderRole = $lastMsg?->sender_role ?? 'system';
            $lastSenderName = match ($lastSenderRole) {
                'admin' => 'Admin ('.($lastMsg?->sender?->name ?? 'Tim').')',
                'customer' => 'Anda',
                default => 'Sistem',
            };

            return [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'service_id' => $o->service_id,
                'service_name' => $o->service_name,
                'service_category' => $o->service?->category ?? 'Layanan',
                'fulfillment_mode' => $o->fulfillment_mode,
                'logistics_choice' => $o->logistics_choice,
                'pricing_mode' => $o->pricing_mode,
                'status' => $o->status,
                'workflow_steps' => $o->resolvedWorkflowSteps(),
                'current_step_index' => $o->status === 'completed'
                    ? count($o->resolvedWorkflowSteps())
                    : (int) $o->current_step_index,
                'payment_status' => $o->payment_status,
                'total_amount' => (float) $o->total_amount,
                'can_pay' => $o->canCustomerPay(),
                'can_complete' => $o->canCustomerComplete(),
                'can_submit_form' => $o->canCustomerSubmitInlineForm(),
                'is_chat_closed' => $o->isChatClosed(),
                'rating' => $o->rating,
                'can_rate' => $o->canCustomerRate(),
                'unread_messages_count' => $o->unread_messages_count,
                'last_message_sender' => $lastSenderName,
                'last_message_sender_role' => $lastSenderRole,
                'last_message_preview' => $lastMsg?->message ?: ($lastMsg?->attachment_path ? '📎 Lampiran file' : 'Ruang chat dibuka'),
                'last_message_at' => $lastMsg?->created_at?->format('H:i · d M') ?? $o->created_at?->format('d M Y, H:i'),
                'last_activity_ts' => $lastMsg?->created_at?->timestamp ?? $o->updated_at?->timestamp ?? 0,
                'created_ts' => $o->created_at?->timestamp ?? 0,
                'created_at' => $o->created_at?->format('d M Y, H:i'),
            ];
        });

        return Inertia::render('Solution::Orders/Index', [
            'orders' => $orders,
            'isManager' => $user->hasAnyRole(['superadmin', 'admin_solution']),
        ]);
    }

    /**
     * Show detailed transaction page with sticky permanent Live Chat.
     */
    public function show(Request $request, SolutionOrder $order): Response
    {
        $user = $request->user();
        $isManager = $user->hasAnyRole(['superadmin', 'admin_solution']);

        abort_unless($order->user_id === $user->id || $isManager, 403);

        if ($order->user_id === $user->id) {
            $order->messages()
                ->where('sender_role', 'admin')
                ->where('is_read', false)
                ->update(['is_read' => true]);
        }

        $order->load(['service', 'messages.sender:id,name']);

        $customerOrders = SolutionOrder::where('user_id', $order->user_id)
            ->withCount([
                'messages as unread_messages_count' => fn ($q) => $q->where('sender_role', 'admin')->where('is_read', false),
            ])
            ->latest('updated_at')
            ->limit(20)
            ->get()
            ->map(fn (SolutionOrder $o) => [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'service_name' => $o->service_name,
                'status' => $o->status,
                'is_chat_closed' => $o->isChatClosed(),
                'unread_messages_count' => $o->unread_messages_count,
            ]);

        return Inertia::render('Solution::Orders/Show', [
            'order' => $this->serializeOrderForCustomer($order, $isManager),
            'customerOrders' => $customerOrders,
            'messages' => $order->messages->map(fn (SolutionOrderMessage $m) => [
                'id' => $m->id,
                'sender_role' => $m->sender_role,
                'message_type' => $m->message_type ?? 'text',
                'sender_name' => $m->sender?->name ?? ($m->sender_role === 'system' ? 'Sistem Sirkelta' : 'Pengguna'),
                'message' => $m->message,
                'attachment_path' => $m->attachment_path ? asset($m->attachment_path) : null,
                'attachment_type' => $m->attachment_type,
                'metadata' => $m->metadata,
                'created_at' => $m->created_at?->format('H:i · d M'),
            ]),
            'settings' => $this->settingsService->getSettings(false),
            'isManager' => $isManager,
        ]);
    }

    /**
     * Process customer payment choice (Midtrans Snap, Manual Transfer/QRIS, or COD).
     */
    public function pay(Request $request, SolutionOrder $order): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        if (! $order->canCustomerPay()) {
            return back()->with('error', 'Pesanan ini belum dapat dibayar atau sudah diproses.');
        }

        $order->loadMissing('service');
        $settings = $this->settingsService->getSettings(false);
        $paymentConfig = $settings['payment'];

        $validated = $request->validate([
            'payment_method' => ['required', 'string', 'in:midtrans,manual_bank,manual_qris,cod'],
            'payment_proof' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], [
            'payment_proof.image' => 'Bukti pembayaran harus berupa gambar (JPG, PNG, WEBP).',
            'payment_proof.max' => 'Ukuran gambar bukti pembayaran maksimal 4 MB.',
        ]);

        $method = $validated['payment_method'];

        if ($method === 'cod') {
            $canCod = $paymentConfig['cod_enabled']
                && ($order->service?->allow_cod ?? false)
                && in_array($order->fulfillment_mode, ['workshop', 'onsite', 'point_to_point'], true);

            if (! $canCod) {
                return back()->with('error', 'Metode Bayar di Tempat (COD) tidak tersedia untuk layanan ini.');
            }

            $order->update([
                'payment_method' => 'cod',
                'payment_status' => 'cod_pending',
            ]);

            SolutionOrderMessage::create([
                'order_id' => $order->id,
                'sender_role' => 'system',
                'message' => 'Customer memilih metode Bayar Tunai di Tempat (COD).',
                'is_read' => true,
            ]);

            return back()->with('success', 'Metode Bayar Tunai (COD) berhasil dipilih. Tim kami segera menindaklanjuti pesanan Anda.');
        }

        if (in_array($method, ['manual_bank', 'manual_qris'], true)) {
            if (! $paymentConfig['manual_enabled']) {
                return back()->with('error', 'Metode pembayaran manual saat ini sedang dinonaktifkan.');
            }

            if (! $request->hasFile('payment_proof')) {
                return back()->withErrors(['payment_proof' => 'Silakan unggah foto bukti transfer / pembayaran QRIS Anda.']);
            }

            $path = $request->file('payment_proof')->store('solution_payments', 'public');

            $order->update([
                'payment_method' => $method,
                'payment_proof_path' => 'storage/'.$path,
                'payment_status' => 'pending_verification',
            ]);

            SolutionOrderMessage::create([
                'order_id' => $order->id,
                'sender_role' => 'system',
                'message' => 'Customer telah mengunggah bukti pembayaran manual. Menunggu verifikasi Admin.',
                'is_read' => false,
            ]);

            return back()->with('success', 'Bukti pembayaran berhasil dikirim! Admin kami segera memverifikasi pembayaran Anda.');
        }

        // Midtrans Snap Payment
        if (! $paymentConfig['midtrans_enabled']) {
            return back()->with('error', 'Pembayaran otomatis Midtrans saat ini belum diaktifkan.');
        }

        $isProduction = WebsiteSetting::get('payment_midtrans_mode', 'sandbox') === 'production';
        $serverKey = trim((string) WebsiteSetting::get('payment_midtrans_server_key', ''));
        $clientKey = trim((string) WebsiteSetting::get('payment_midtrans_client_key', ''));

        if (
            (str_contains(strtolower($serverKey), '-client-') || str_starts_with($serverKey, 'SB-Mid-client') || str_starts_with($serverKey, 'Mid-client'))
            && (str_contains(strtolower($clientKey), '-server-') || str_starts_with($clientKey, 'SB-Mid-server') || str_starts_with($clientKey, 'Mid-server'))
        ) {
            [$serverKey, $clientKey] = [$clientKey, $serverKey];
        }

        if ($serverKey === '') {
            return back()->with('error', 'Midtrans Server Key belum dikonfigurasi oleh Administrator.');
        }

        $snapUrl = $isProduction
            ? 'https://app.midtrans.com/snap/v1/transactions'
            : 'https://app.sandbox.midtrans.com/snap/v1/transactions';

        $midtransOrderId = $order->order_number.'-'.now()->format('His');
        $grossAmount = (int) round((float) $order->total_amount);

        try {
            $res = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->timeout(15)
                ->post($snapUrl, [
                    'transaction_details' => [
                        'order_id' => $midtransOrderId,
                        'gross_amount' => $grossAmount,
                    ],
                    'customer_details' => [
                        'first_name' => $request->user()->name,
                        'email' => $request->user()->email,
                        'phone' => $order->customer_phone ?: '',
                    ],
                    'item_details' => [
                        [
                            'id' => 'SOL-'.$order->id,
                            'price' => $grossAmount,
                            'quantity' => 1,
                            'name' => mb_substr($order->service_name, 0, 50),
                        ],
                    ],
                ]);

            if (! $res->successful() || empty($res->json('token'))) {
                return back()->with('error', 'Gagal membuat sesi pembayaran Midtrans. Silakan coba lagi atau gunakan metode manual.');
            }

            $order->update([
                'payment_method' => 'midtrans',
                'midtrans_order_id' => $midtransOrderId,
                'midtrans_snap_token' => (string) $res->json('token'),
            ]);

            return back()->with('success', 'Sesi pembayaran otomatis siap. Silakan selesaikan pembayaran pada jendela Midtrans.');
        } catch (\Throwable) {
            return back()->with('error', 'Terjadi kendala koneksi ke Midtrans. Silakan coba beberapa saat lagi.');
        }
    }

    /**
     * Verify Midtrans transaction status directly with Midtrans API.
     */
    public function verifyMidtrans(Request $request, SolutionOrder $order): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id || $request->user()->hasAnyRole(['superadmin', 'admin_solution']), 403);

        if ($order->payment_status === 'paid') {
            return back()->with('success', 'Pembayaran pesanan ini sudah lunas.');
        }

        if (! $order->midtrans_order_id) {
            return back()->with('error', 'Belum ada sesi transaksi Midtrans pada pesanan ini.');
        }

        $isProduction = WebsiteSetting::get('payment_midtrans_mode', 'sandbox') === 'production';
        $serverKey = trim((string) WebsiteSetting::get('payment_midtrans_server_key', ''));
        $statusUrl = ($isProduction ? 'https://api.midtrans.com/v2/' : 'https://api.sandbox.midtrans.com/v2/')
            .$order->midtrans_order_id.'/status';

        try {
            $res = Http::withBasicAuth($serverKey, '')->acceptJson()->timeout(12)->get($statusUrl);
            $txStatus = (string) $res->json('transaction_status', '');
            $fraudStatus = (string) $res->json('fraud_status', 'accept');

            if ($txStatus === 'settlement' || ($txStatus === 'capture' && $fraudStatus === 'accept')) {
                $updates = [
                    'payment_status' => 'paid',
                    'paid_at' => now(),
                ];

                if ($order->fulfillment_mode === 'digital_instant') {
                    $updates['status'] = 'completed';
                    $updates['completed_at'] = now();
                } elseif ($order->status === 'approved') {
                    $updates['status'] = 'in_progress';
                }

                $order->update($updates);
                $this->settingsService->syncPaidOrderToKeuangan($order);

                SolutionOrderMessage::create([
                    'order_id' => $order->id,
                    'sender_role' => 'system',
                    'message' => 'Pembayaran otomatis via Midtrans berhasil dikonfirmasi LUNAS.',
                    'is_read' => true,
                ]);

                return back()->with('success', 'Pembayaran berhasil dikonfirmasi lunas! Terima kasih.');
            }

            if (in_array($txStatus, ['expire', 'cancel', 'deny'], true)) {
                $order->update([
                    'midtrans_snap_token' => null,
                    'midtrans_order_id' => null,
                ]);

                return back()->with('error', 'Sesi pembayaran Midtrans telah kedaluwarsa atau dibatalkan. Silakan klik Bayar Sekarang lagi.');
            }

            return back()->with('error', 'Pembayaran masih menunggu penyelesaian dari pihak penyedia pembayaran.');
        } catch (\Throwable) {
            return back()->with('error', 'Gagal memeriksa status Midtrans saat ini.');
        }
    }

    /**
     * Submit a 1-5 star rating & optional review comment for a completed order.
     */
    public function rateOrder(Request $request, SolutionOrder $order): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        if ($order->status !== 'completed') {
            return back()->with('error', 'Penilaian hanya dapat diberikan setelah pesanan selesai.');
        }

        if ($order->rating !== null) {
            return back()->with('error', 'Anda sudah memberikan penilaian untuk pesanan ini.');
        }

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'review_comment' => ['nullable', 'string', 'max:1000'],
        ], [
            'rating.required' => 'Silakan pilih rating bintang 1 sampai 5.',
            'rating.between' => 'Rating harus antara 1 sampai 5 bintang.',
            'review_comment.max' => 'Ulasan maksimal 1.000 karakter.',
        ]);

        $comment = isset($validated['review_comment']) ? trim((string) $validated['review_comment']) : null;

        $order->update([
            'rating' => (int) $validated['rating'],
            'review_comment' => $comment !== '' ? $comment : null,
            'rated_at' => now(),
        ]);

        SolutionOrderMessage::create([
            'order_id' => $order->id,
            'sender_role' => 'system',
            'message' => "Customer memberikan penilaian {$order->rating}/5 bintang untuk layanan ini.",
            'is_read' => false,
        ]);

        return back()->with('success', 'Terima kasih! Penilaian bintang Anda berhasil disimpan.');
    }

    /**
     * Protected download endpoint for digital products (Ebook) or final design deliverables.
     */
    public function downloadDigitalProduct(Request $request, SolutionOrder $order): BinaryFileResponse
    {
        $user = $request->user();
        $isManager = $user->hasAnyRole(['superadmin', 'admin_solution']);

        abort_unless($order->user_id === $user->id || $isManager, 403);
        abort_unless($isManager || $order->canCustomerAccessDeliverables(), 403, 'Selesaikan pembayaran terlebih dahulu untuk mengunduh file ini.');

        $order->loadMissing('service');
        $filePath = $order->service?->digital_file_path;

        abort_if(! $filePath || ! Storage::disk('local')->exists($filePath), 404, 'File produk digital tidak ditemukan.');

        return response()->download(Storage::disk('local')->path($filePath));
    }

    /**
     * Serialize order while protecting locked digital assets until payment is settled.
     *
     * @return array<string, mixed>
     */
    public function serializeOrderForCustomer(SolutionOrder $order, bool $isManager = false): array
    {
        $unlocked = $isManager || $order->canCustomerAccessDeliverables();
        $service = $order->service;

        $deliverableFiles = [];
        if ($unlocked && is_array($order->deliverable_files)) {
            $deliverableFiles = array_map(fn (array $f) => [
                'path' => asset($f['path']),
                'type' => $f['type'] ?? 'file',
                'original_name' => $f['original_name'] ?? basename($f['path']),
            ], $order->deliverable_files);
        }

        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'service_name' => $order->service_name,
            'fulfillment_mode' => $order->fulfillment_mode,
            'workflow_steps' => $order->resolvedWorkflowSteps(),
            'current_step_index' => $order->status === 'completed'
                ? count($order->resolvedWorkflowSteps())
                : (int) $order->current_step_index,
            'logistics_choice' => $order->logistics_choice,
            'pricing_mode' => $order->pricing_mode,
            'payment_flow' => $order->payment_flow,
            'status' => $order->status,
            'payment_status' => $order->payment_status,
            'payment_method' => $order->payment_method,
            'payment_proof_url' => $order->payment_proof_path ? asset($order->payment_proof_path) : null,
            'midtrans_snap_token' => $order->midtrans_snap_token,
            'paid_at' => $order->paid_at?->format('d M Y, H:i'),
            'customer_phone' => $order->customer_phone,
            'customer_notes' => $order->customer_notes,
            'form_answers' => $order->form_answers ?? [],
            'evidence_files' => array_map(fn (array $f) => [
                'url' => asset($f['path']),
                'type' => $f['type'] ?? 'image',
                'original_name' => $f['original_name'] ?? 'Bukti',
            ], $order->evidence_files ?? []),
            'pickup_lat' => $order->pickup_lat,
            'pickup_lng' => $order->pickup_lng,
            'pickup_address' => $order->pickup_address,
            'dropoff_lat' => $order->dropoff_lat,
            'dropoff_lng' => $order->dropoff_lng,
            'dropoff_address' => $order->dropoff_address,
            'distance_km' => (float) $order->distance_km,
            'base_price' => (float) $order->base_price,
            'addons_amount' => (float) $order->addons_amount,
            'admin_adjustment_amount' => (float) $order->admin_adjustment_amount,
            'shipping_fee' => (float) $order->shipping_fee,
            'total_amount' => (float) $order->total_amount,
            'admin_notes' => $order->admin_notes,
            'follow_up_plan' => $order->follow_up_plan,
            'can_pay' => $order->canCustomerPay(),
            'allow_cod' => (bool) ($service?->allow_cod ?? false),
            'can_access_deliverables' => $unlocked,
            'deliverable_files' => $deliverableFiles,
            'deliverable_url' => $unlocked ? ($order->deliverable_url ?: $service?->digital_access_url) : null,
            'has_digital_download' => (bool) ($service?->digital_file_path),
            'digital_download_url' => ($unlocked && $service?->digital_file_path)
                ? route('solution.orders.download', $order)
                : null,
            'digital_notes' => $unlocked ? $service?->digital_notes : null,
            'deliverables_locked_count' => (! $unlocked && is_array($order->deliverable_files)) ? count($order->deliverable_files) : 0,
            'created_at' => $order->created_at?->format('d M Y, H:i'),
            'approved_at' => $order->approved_at?->format('d M Y, H:i'),
            'completed_at' => $order->completed_at?->format('d M Y, H:i'),
            'form_requested_at' => $order->form_requested_at?->format('d M Y, H:i'),
            'form_submitted_at' => $order->form_submitted_at?->format('d M Y, H:i'),
            'is_chat_closed' => $order->isChatClosed(),
            'chat_closed_at' => $order->chat_closed_at?->format('d M Y, H:i'),
            'can_complete' => $order->canCustomerComplete(),
            'can_submit_form' => $order->canCustomerSubmitInlineForm(),
            'service_form' => $service ? [
                'id' => $service->id,
                'name' => $service->name,
                'fulfillment_mode' => $service->fulfillment_mode,
                'pricing_mode' => $service->pricing_mode,
                'base_price' => (float) $service->base_price,
                'allow_dropoff' => (bool) $service->allow_dropoff,
                'allow_pickup_delivery' => (bool) $service->allow_pickup_delivery,
                'require_evidence_upload' => (bool) $service->require_evidence_upload,
                'max_evidence_files' => (int) $service->max_evidence_files,
                'custom_fields' => $service->custom_fields ?? [],
            ] : null,
            'rating' => $order->rating,
            'review_comment' => $order->review_comment,
            'rated_at' => $order->rated_at?->format('d M Y, H:i'),
            'can_rate' => $order->canCustomerRate(),
        ];
    }
}
