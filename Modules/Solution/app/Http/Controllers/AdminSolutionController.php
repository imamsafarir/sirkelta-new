<?php

namespace Modules\Solution\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\WebsiteSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Keuangan\Models\Wallet;
use Modules\Solution\Models\SolutionOrder;
use Modules\Solution\Models\SolutionOrderMessage;
use Modules\Solution\Models\SolutionService;
use Modules\Solution\Services\SolutionSettingsService;

class AdminSolutionController extends Controller
{
    public function __construct(public SolutionSettingsService $settingsService) {}

    /**
     * Admin order management queue & operational summary.
     */
    public function ordersIndex(Request $request): Response
    {
        $statusFilter = (string) $request->query('status', 'all');
        $search = trim((string) $request->query('q', ''));
        $sort = (string) $request->query('sort', 'priority');
        $serviceId = $request->query('service_id') ? (int) $request->query('service_id') : null;
        $fulfillmentMode = (string) $request->query('mode', 'all');

        $query = SolutionOrder::with([
            'user:id,name,email,username',
            'latestHumanMessage.sender:id,name',
            'latestMessage.sender:id,name',
        ])
            ->withCount([
                'messages as unread_customer_messages' => fn ($q) => $q->where('sender_role', 'customer')->where('is_read', false),
            ])
            ->withMax('messages as last_chat_at', 'created_at');

        if ($serviceId) {
            $query->where('service_id', $serviceId);
        }

        if ($fulfillmentMode !== 'all' && in_array($fulfillmentMode, ['workshop', 'onsite', 'point_to_point', 'creative', 'digital_instant'], true)) {
            $query->where('fulfillment_mode', $fulfillmentMode);
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('order_number', 'like', $like)
                    ->orWhere('service_name', 'like', $like)
                    ->orWhere('customer_phone', 'like', $like)
                    ->orWhereHas('user', function ($uq) use ($like) {
                        $uq->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('username', 'like', $like);
                    });
            });
        }

        if ($statusFilter === 'unread_chat') {
            $query->whereHas('messages', fn ($q) => $q->where('sender_role', 'customer')->where('is_read', false));
        } elseif ($statusFilter === 'pending_payment_verification') {
            $query->where('payment_status', 'pending_verification');
        } elseif ($statusFilter !== 'all') {
            $query->where('status', $statusFilter);
        }

        match ($sort) {
            'latest_activity' => $query->orderByDesc('last_chat_at')->latest('updated_at'),
            'waiting_admin' => $query
                ->orderByRaw("CASE WHEN (SELECT sender_role FROM solution_order_messages WHERE solution_order_messages.order_id = solution_orders.id AND sender_role IN ('customer', 'admin') ORDER BY id DESC LIMIT 1) = 'customer' THEN 0 ELSE 1 END")
                ->orderByDesc('last_chat_at'),
            'oldest' => $query->oldest('created_at'),
            'newest' => $query->latest('created_at'),
            default => $query
                ->orderByRaw('CASE WHEN unread_customer_messages > 0 THEN 0 ELSE 1 END')
                ->orderByDesc('last_chat_at')
                ->latest('updated_at'),
        };

        $orders = $query->paginate(20)->withQueryString()->through(function (SolutionOrder $o): array {
            $lastMsg = $o->latestHumanMessage ?? $o->latestMessage;
            $lastSenderRole = $lastMsg?->sender_role ?? 'system';
            $lastSenderName = match ($lastSenderRole) {
                'customer' => $lastMsg?->sender?->name ?? ($o->user?->name ?? 'Pelanggan'),
                'admin' => 'Anda ('.($lastMsg?->sender?->name ?? 'Admin').')',
                default => 'Sistem',
            };
            $steps = $o->resolvedWorkflowSteps();

            return [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'customer_name' => $o->user?->name ?? 'Pelanggan',
                'customer_email' => $o->user?->email ?? '-',
                'customer_phone' => $o->customer_phone,
                'service_name' => $o->service_name,
                'fulfillment_mode' => $o->fulfillment_mode,
                'logistics_choice' => $o->logistics_choice,
                'status' => $o->status,
                'workflow_steps' => $steps,
                'current_step_index' => $o->status === 'completed' ? count($steps) : (int) $o->current_step_index,
                'payment_status' => $o->payment_status,
                'payment_method' => $o->payment_method,
                'total_amount' => (float) $o->total_amount,
                'is_chat_closed' => $o->isChatClosed(),
                'last_message_sender' => $lastSenderName,
                'last_message_sender_role' => $lastSenderRole,
                'last_message_preview' => $lastMsg?->message ?: ($lastMsg?->attachment_path ? '📎 Lampiran file' : 'Ruang chat dibuka'),
                'last_message_at' => $lastMsg?->created_at?->format('H:i · d M') ?? $o->created_at?->format('d M Y, H:i'),
                'unread_customer_messages' => $o->unread_customer_messages,
                'created_at' => $o->created_at?->format('d M Y, H:i'),
            ];
        });

        $stats = [
            'unread_chats' => SolutionOrder::whereHas('messages', fn ($q) => $q->where('sender_role', 'customer')->where('is_read', false))->count(),
            'pending_review' => SolutionOrder::where('status', 'pending_review')->count(),
            'pending_verification' => SolutionOrder::where('payment_status', 'pending_verification')->count(),
            'in_progress' => SolutionOrder::whereIn('status', ['approved', 'in_progress', 'ready'])->count(),
            'completed' => SolutionOrder::where('status', 'completed')->count(),
        ];

        $serviceOptions = SolutionService::orderBy('name')
            ->get(['id', 'name', 'category'])
            ->map(fn (SolutionService $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'category' => $s->category,
            ]);

        return Inertia::render('Solution::Admin/OrdersIndex', [
            'orders' => $orders,
            'stats' => $stats,
            'serviceOptions' => $serviceOptions,
            'currentFilter' => $statusFilter,
            'currentSearch' => $search,
            'currentSort' => $sort,
            'currentServiceId' => $serviceId ? (string) $serviceId : '',
            'currentMode' => $fulfillmentMode,
            'isSuperadmin' => $request->user()->hasRole('superadmin'),
        ]);
    }

    /**
     * Admin detailed order workspace (ACC, pricing quote, deliverables upload, payment verification, & live chat).
     */
    public function orderShow(Request $request, SolutionOrder $order): Response
    {
        $order->messages()
            ->where('sender_role', 'customer')
            ->where('is_read', false)
            ->update(['is_read' => true]);

        $order->load(['user:id,name,email,username', 'service', 'messages.sender:id,name']);

        $activeOrders = SolutionOrder::with('user:id,name')
            ->whereNull('chat_closed_at')
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->withCount([
                'messages as unread_customer_messages' => fn ($q) => $q->where('sender_role', 'customer')->where('is_read', false),
            ])
            ->latest('updated_at')
            ->limit(15)
            ->get()
            ->map(fn (SolutionOrder $o) => [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'customer_name' => $o->user?->name ?? 'Pelanggan',
                'service_name' => $o->service_name,
                'status' => $o->status,
                'unread_customer_messages' => $o->unread_customer_messages,
            ]);

        return Inertia::render('Solution::Admin/OrderShow', [
            'activeOrders' => $activeOrders,
            'order' => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'customer' => [
                    'name' => $order->user?->name ?? 'Pelanggan',
                    'email' => $order->user?->email ?? '-',
                    'username' => $order->user?->username ?? '-',
                    'phone' => $order->customer_phone,
                ],
                'service_name' => $order->service_name,
                'fulfillment_mode' => $order->fulfillment_mode,
                'workflow_steps' => $order->resolvedWorkflowSteps(),
                'current_step_index' => $order->status === 'completed'
                    ? count($order->resolvedWorkflowSteps())
                    : (int) $order->current_step_index,
                'payment_requested_at' => $order->payment_requested_at?->format('d M Y, H:i'),
                'logistics_choice' => $order->logistics_choice,
                'pricing_mode' => $order->pricing_mode,
                'payment_flow' => $order->payment_flow,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'payment_method' => $order->payment_method,
                'payment_proof_url' => $order->payment_proof_path ? asset($order->payment_proof_path) : null,
                'paid_at' => $order->paid_at?->format('d M Y, H:i'),
                'keuangan_synced' => $order->keuangan_transaction_id !== null,
                'customer_notes' => $order->customer_notes,
                'form_answers' => $order->form_answers ?? [],
                'service_custom_fields' => array_map(
                    fn (array $f) => ['key' => (string) ($f['key'] ?? ''), 'label' => (string) ($f['label'] ?? '')],
                    $order->service?->custom_fields ?? []
                ),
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
                'deliverable_url' => $order->deliverable_url,
                'deliverable_files' => array_map(fn (array $f) => [
                    'url' => asset($f['path']),
                    'path' => $f['path'],
                    'type' => $f['type'] ?? 'file',
                    'original_name' => $f['original_name'] ?? basename($f['path']),
                ], $order->deliverable_files ?? []),
                'created_at' => $order->created_at?->format('d M Y, H:i'),
                'approved_at' => $order->approved_at?->format('d M Y, H:i'),
                'completed_at' => $order->completed_at?->format('d M Y, H:i'),
                'form_requested_at' => $order->form_requested_at?->format('d M Y, H:i'),
                'form_submitted_at' => $order->form_submitted_at?->format('d M Y, H:i'),
                'is_chat_closed' => $order->isChatClosed(),
                'chat_closed_at' => $order->chat_closed_at?->format('d M Y, H:i'),
                'rating' => $order->rating,
                'review_comment' => $order->review_comment,
                'rated_at' => $order->rated_at?->format('d M Y, H:i'),
            ],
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
            'isSuperadmin' => $request->user()->hasRole('superadmin'),
        ]);
    }

    /**
     * Push the interactive service order form (or revision request) directly into the customer's realtime chat.
     */
    public function sendOrderFormToChat(Request $request, SolutionOrder $order): RedirectResponse
    {
        if ($order->isChatClosed()) {
            return back()->with('error', 'Ruang chat pesanan ini sudah ditutup.');
        }

        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
            'is_revision' => ['nullable', 'boolean'],
            'revision_fields' => ['nullable', 'array', 'max:15'],
            'revision_fields.*' => ['string', 'max:120'],
        ]);

        $isRevision = (bool) ($validated['is_revision'] ?? false);
        $revisionFields = array_values(array_filter(array_map(fn ($f) => trim((string) $f), $validated['revision_fields'] ?? [])));

        $order->loadMissing('service');
        $updates = [
            'form_requested_at' => now(),
            'form_submitted_at' => null,
        ];

        if ($isRevision && $order->payment_status !== 'paid') {
            $updates['status'] = 'revision_needed';
        }

        $order->update($updates);

        $note = trim((string) ($validated['note'] ?? ''));
        $defaultMessage = $isRevision
            ? "Admin meminta revisi pada form pemesanan {$order->service_name}. Silakan perbaiki bagian yang ditandai di bawah ini."
            : "Silakan lengkapi form pemesanan untuk layanan {$order->service_name} langsung di bawah ini agar kami dapat memproses pesanan Anda.";

        SolutionOrderMessage::create([
            'order_id' => $order->id,
            'sender_id' => $request->user()->id,
            'sender_role' => 'admin',
            'message_type' => 'form_request',
            'message' => $note !== '' ? $note : $defaultMessage,
            'metadata' => [
                'service_name' => $order->service_name,
                'fields_count' => count($order->service?->custom_fields ?? []),
                'is_revision' => $isRevision,
                'revision_fields' => $revisionFields,
            ],
            'is_read' => false,
        ]);

        return back()->with(
            'success',
            $isRevision
                ? 'Permintaan revisi form berhasil dikirim ke ruang chat pelanggan.'
                : 'Form pesanan berhasil dikirim ke ruang chat pelanggan.'
        );
    }

    /**
     * Advance or jump to a specific custom workflow step on an order.
     */
    public function advanceOrderStep(Request $request, SolutionOrder $order): RedirectResponse
    {
        if ($order->isChatClosed()) {
            return back()->with('error', 'Ruang chat pesanan ini sudah ditutup.');
        }

        $steps = $order->resolvedWorkflowSteps();
        $maxIndex = max(0, count($steps) - 1);

        $validated = $request->validate([
            'step_index' => ['required', 'integer', 'min:0', "max:{$maxIndex}"],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $stepIndex = (int) $validated['step_index'];
        $stepLabel = $steps[$stepIndex] ?? 'Tahap Berikutnya';
        $note = trim((string) ($validated['note'] ?? ''));
        $isFinalStep = $stepIndex >= $maxIndex;

        $updates = [
            'workflow_steps' => $steps,
            'current_step_index' => $isFinalStep ? count($steps) : $stepIndex,
        ];

        if ($isFinalStep) {
            $updates['status'] = 'completed';
            $updates['completed_at'] = $order->completed_at ?? now();
            $updates['chat_closed_at'] = $order->chat_closed_at ?? now();
        } elseif (in_array($order->status, ['chatting', 'pending_review', 'approved'], true) && $stepIndex > 0) {
            $updates['status'] = 'in_progress';
        }

        $order->update($updates);

        $suffix = $note !== '' ? " — {$note}" : '';
        SolutionOrderMessage::create([
            'order_id' => $order->id,
            'sender_id' => $request->user()->id,
            'sender_role' => 'system',
            'message_type' => $isFinalStep ? 'rating_prompt' : 'system',
            'message' => $isFinalStep
                ? "Admin menandai tahap akhir [{$stepLabel}] selesai dan menutup ruang chat. Silakan berikan penilaian bintang 1–5!"
                : "Tahap pesanan diperbarui → [{$stepLabel}]{$suffix}",
            'is_read' => false,
        ]);

        return back()->with('success', "Tahap pesanan diperbarui ke \"{$stepLabel}\".");
    }

    /**
     * Flexibly push a payment bill into chat at any stage (upfront, DP, or final settlement).
     */
    public function sendPaymentBillToChat(Request $request, SolutionOrder $order): RedirectResponse
    {
        if ($order->isChatClosed()) {
            return back()->with('error', 'Ruang chat pesanan ini sudah ditutup.');
        }

        if ($order->payment_status === 'paid') {
            return back()->with('error', 'Pesanan ini sudah berstatus LUNAS.');
        }

        $validated = $request->validate([
            'base_price' => ['required', 'numeric', 'min:0'],
            'admin_adjustment_amount' => ['nullable', 'numeric'],
            'shipping_fee' => ['nullable', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $basePrice = (float) $validated['base_price'];
        $adjustment = (float) ($validated['admin_adjustment_amount'] ?? $order->admin_adjustment_amount);
        $shipping = (float) ($validated['shipping_fee'] ?? $order->shipping_fee);
        $totalAmount = max(0.0, $basePrice + (float) $order->addons_amount + $adjustment + $shipping);

        if ($totalAmount <= 0) {
            return back()->withErrors(['base_price' => 'Total tagihan harus lebih dari Rp 0.']);
        }

        $nextStatus = in_array($order->status, ['chatting', 'pending_review', 'revision_needed'], true)
            ? 'approved'
            : $order->status;

        $order->update([
            'status' => $nextStatus,
            'base_price' => $basePrice,
            'admin_adjustment_amount' => $adjustment,
            'shipping_fee' => $shipping,
            'total_amount' => $totalAmount,
            'payment_requested_at' => now(),
            'approved_by' => $order->approved_by ?? $request->user()->id,
            'approved_at' => $order->approved_at ?? now(),
        ]);

        $priceFormatted = 'Rp '.number_format($totalAmount, 0, ',', '.');
        $note = trim((string) ($validated['note'] ?? ''));
        $message = $note !== ''
            ? "{$note} (Total tagihan: {$priceFormatted})"
            : "Tagihan sebesar {$priceFormatted} telah dikirim oleh Admin. Silakan lakukan pembayaran langsung di bawah ini.";

        SolutionOrderMessage::create([
            'order_id' => $order->id,
            'sender_id' => $request->user()->id,
            'sender_role' => 'system',
            'message_type' => 'payment_card',
            'message' => $message,
            'metadata' => [
                'total_amount' => $totalAmount,
                'status' => $nextStatus,
            ],
            'is_read' => false,
        ]);

        return back()->with('success', "Tagihan {$priceFormatted} berhasil dikirim ke ruang chat pelanggan.");
    }

    /**
     * Admin ACC, status progression, quote/price adjustment, notes, follow-up plan, & deliverables upload.
     */
    public function updateOrderReview(Request $request, SolutionOrder $order): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:chatting,pending_review,revision_needed,approved,in_progress,ready,completed,cancelled'],
            'base_price' => ['nullable', 'numeric', 'min:0'],
            'admin_adjustment_amount' => ['nullable', 'numeric'],
            'shipping_fee' => ['nullable', 'numeric', 'min:0'],
            'admin_notes' => ['nullable', 'string', 'max:3000'],
            'follow_up_plan' => ['nullable', 'string', 'max:255'],
            'deliverable_url' => ['nullable', 'url', 'max:500'],
            'deliverable_files' => ['nullable', 'array', 'max:8'],
            'deliverable_files.*' => ['file', 'mimes:jpg,jpeg,png,webp,mp4,pdf,zip', 'max:30720'],
        ]);

        $oldStatus = $order->status;
        $newStatus = $validated['status'];

        $basePrice = $order->payment_status === 'paid'
            ? (float) $order->base_price
            : (float) ($validated['base_price'] ?? $order->base_price);

        $adjustment = $order->payment_status === 'paid'
            ? (float) $order->admin_adjustment_amount
            : (float) ($validated['admin_adjustment_amount'] ?? $order->admin_adjustment_amount);

        $shipping = $order->payment_status === 'paid'
            ? (float) $order->shipping_fee
            : (float) ($validated['shipping_fee'] ?? $order->shipping_fee);

        $totalAmount = max(0.0, $basePrice + (float) $order->addons_amount + $adjustment + $shipping);

        $existingDeliverables = is_array($order->deliverable_files) ? $order->deliverable_files : [];
        if ($request->hasFile('deliverable_files')) {
            foreach ($request->file('deliverable_files') as $file) {
                $mime = (string) $file->getMimeType();
                $type = str_starts_with($mime, 'image/')
                    ? 'image'
                    : (str_starts_with($mime, 'video/') ? 'video' : 'file');
                $stored = $file->store('solution_deliverables', 'public');
                $existingDeliverables[] = [
                    'path' => 'storage/'.$stored,
                    'type' => $type,
                    'original_name' => $file->getClientOriginalName(),
                ];
            }
        }

        $isNewlyApproved = $order->approved_at === null && in_array($newStatus, ['approved', 'in_progress', 'ready', 'completed'], true);

        $order->update([
            'status' => $newStatus,
            'base_price' => $basePrice,
            'admin_adjustment_amount' => $adjustment,
            'shipping_fee' => $shipping,
            'total_amount' => $totalAmount,
            'admin_notes' => $validated['admin_notes'] ?? null,
            'follow_up_plan' => $validated['follow_up_plan'] ?? null,
            'deliverable_url' => $validated['deliverable_url'] ?? null,
            'deliverable_files' => $existingDeliverables,
            'approved_by' => $isNewlyApproved ? $request->user()->id : $order->approved_by,
            'approved_at' => $isNewlyApproved ? now() : $order->approved_at,
            'completed_at' => $newStatus === 'completed' ? ($order->completed_at ?? now()) : $order->completed_at,
            'chat_closed_at' => in_array($newStatus, ['completed', 'cancelled'], true) ? ($order->chat_closed_at ?? now()) : $order->chat_closed_at,
        ]);

        if ($oldStatus !== $newStatus || $isNewlyApproved) {
            $statusLabels = [
                'chatting' => 'Diskusi Awal (Live Chat)',
                'pending_review' => 'Menunggu Review',
                'revision_needed' => 'Perlu Info Tambahan dari Customer',
                'approved' => 'Disetujui (ACC)',
                'in_progress' => 'Sedang Dikerjakan',
                'ready' => 'Selesai Dikerjakan / Siap Diserahkan',
                'completed' => 'Tuntas',
                'cancelled' => 'Dibatalkan',
            ];

            $label = $statusLabels[$newStatus] ?? $newStatus;
            $priceFormatted = 'Rp '.number_format($totalAmount, 0, ',', '.');
            $followUpSuffix = ! empty($validated['follow_up_plan']) ? " · Tindak lanjut: {$validated['follow_up_plan']}" : '';

            $messageType = 'system';
            $metadata = null;
            if ($order->canCustomerPay() && ($isNewlyApproved || ($oldStatus !== 'approved' && $newStatus === 'approved'))) {
                $messageType = 'payment_card';
                $metadata = [
                    'total_amount' => $totalAmount,
                    'status' => $newStatus,
                ];
            } elseif ($newStatus === 'completed') {
                $messageType = 'rating_prompt';
            }

            SolutionOrderMessage::create([
                'order_id' => $order->id,
                'sender_role' => 'system',
                'message_type' => $messageType,
                'message' => "Admin memperbarui status menjadi [{$label}] dengan total biaya {$priceFormatted}{$followUpSuffix}.",
                'metadata' => $metadata,
                'is_read' => false,
            ]);
        }

        return back()->with('success', 'Status, rincian biaya, dan tindak lanjut pesanan berhasil diperbarui.');
    }

    /**
     * Approve or reject manual payment proof / confirm COD settlement, and auto-sync to Sirkelta Keuangan.
     */
    public function confirmOrderPayment(Request $request, SolutionOrder $order): RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'string', 'in:approve,reject'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        if ($validated['action'] === 'reject') {
            $order->update([
                'payment_status' => 'unpaid',
            ]);

            $reasonText = ! empty($validated['reason']) ? " Alasan: {$validated['reason']}" : '';
            SolutionOrderMessage::create([
                'order_id' => $order->id,
                'sender_role' => 'system',
                'message' => "Bukti pembayaran ditolak oleh Admin.{$reasonText} Silakan unggah ulang bukti yang valid.",
                'is_read' => false,
            ]);

            return back()->with('success', 'Pembayaran ditolak dan dikembalikan ke status Belum Dibayar.');
        }

        $nextStatus = $order->status;
        if ($order->fulfillment_mode === 'digital_instant') {
            $nextStatus = 'completed';
        } elseif ($order->status === 'approved') {
            $nextStatus = 'in_progress';
        }

        $order->update([
            'payment_status' => 'paid',
            'paid_at' => now(),
            'status' => $nextStatus,
            'completed_at' => $nextStatus === 'completed' ? ($order->completed_at ?? now()) : $order->completed_at,
            'chat_closed_at' => $nextStatus === 'completed' ? ($order->chat_closed_at ?? now()) : $order->chat_closed_at,
        ]);

        $syncedTx = $this->settingsService->syncPaidOrderToKeuangan($order);

        SolutionOrderMessage::create([
            'order_id' => $order->id,
            'sender_role' => 'system',
            'message' => 'Pembayaran telah dikonfirmasi LUNAS oleh Admin.',
            'is_read' => false,
        ]);

        $syncInfo = $syncedTx ? ' & tercatat otomatis ke Dompet Sirkelta Keuangan.' : '.';

        return back()->with('success', 'Pembayaran berhasil dikonfirmasi LUNAS'.$syncInfo);
    }

    /**
     * Manage Solution Service & Digital Product Catalog + Dynamic Custom Fields Builder.
     */
    public function servicesIndex(Request $request): Response
    {
        $services = SolutionService::withCount([
            'orders as orders_count' => fn ($q) => $q->where('status', '!=', 'cancelled'),
            'orders as ratings_count' => fn ($q) => $q->whereNotNull('rating'),
        ])
            ->withAvg([
                'orders as rating_avg' => fn ($q) => $q->whereNotNull('rating'),
            ], 'rating')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (SolutionService $s) => [
                ...$s->toArray(),
                'workflow_steps' => $s->resolvedWorkflowSteps(),
                'thumbnail_image_url' => $s->thumbnail_image ? asset($s->thumbnail_image) : null,
                'orders_count' => (int) ($s->orders_count ?? 0),
                'rating_avg' => $s->rating_avg !== null ? round((float) $s->rating_avg, 1) : null,
                'ratings_count' => (int) ($s->ratings_count ?? 0),
                'public_order_url' => route('solution.public.order', $s->slug),
            ]);

        return Inertia::render('Solution::Admin/ServicesIndex', [
            'services' => $services,
            'presets' => SolutionService::presets(),
            'baseShortUrl' => url('/s').'/',
            'isSuperadmin' => $request->user()->hasRole('superadmin'),
        ]);
    }

    public function storeService(Request $request): RedirectResponse
    {
        $validated = $this->validateServicePayload($request);

        $slug = $validated['slug'];
        if (empty($slug)) {
            $slugBase = Str::slug($validated['name']) ?: 'layanan';
            $slug = $slugBase;
            $counter = 1;
            while (SolutionService::where('slug', $slug)->exists()) {
                $slug = $slugBase.'-'.$counter++;
            }
        }

        $digitalFilePath = null;
        if ($request->hasFile('digital_file')) {
            $digitalFilePath = $request->file('digital_file')->store('solution_digital_products', 'local');
        }

        $thumbnailImagePath = null;
        if ($request->hasFile('thumbnail_image')) {
            $storedThumb = $request->file('thumbnail_image')->store('solution_thumbnails', 'public');
            $thumbnailImagePath = 'storage/'.$storedThumb;
        }

        SolutionService::create([
            ...$validated,
            'slug' => $slug,
            'thumbnail_image' => $thumbnailImagePath,
            'digital_file_path' => $digitalFilePath,
        ]);

        return back()->with('success', 'Layanan / produk baru berhasil ditambahkan ke katalog Sirkelta Solution.');
    }

    public function updateService(Request $request, SolutionService $service): RedirectResponse
    {
        $validated = $this->validateServicePayload($request, $service);

        $slug = ! empty($validated['slug']) ? $validated['slug'] : $service->slug;

        $digitalFilePath = $service->digital_file_path;
        if ($request->hasFile('digital_file')) {
            if ($digitalFilePath && Storage::disk('local')->exists($digitalFilePath)) {
                Storage::disk('local')->delete($digitalFilePath);
            }
            $digitalFilePath = $request->file('digital_file')->store('solution_digital_products', 'local');
        }

        $thumbnailImagePath = $service->thumbnail_image;
        if ($request->boolean('remove_thumbnail_image') && ! $request->hasFile('thumbnail_image')) {
            $this->deletePublicStorageFile($thumbnailImagePath);
            $thumbnailImagePath = null;
        } elseif ($request->hasFile('thumbnail_image')) {
            $this->deletePublicStorageFile($thumbnailImagePath);
            $storedThumb = $request->file('thumbnail_image')->store('solution_thumbnails', 'public');
            $thumbnailImagePath = 'storage/'.$storedThumb;
        }

        $service->update([
            ...$validated,
            'slug' => $slug,
            'thumbnail_image' => $thumbnailImagePath,
            'digital_file_path' => $digitalFilePath,
        ]);

        return back()->with('success', "Layanan \"{$service->name}\" berhasil diperbarui.");
    }

    public function destroyService(SolutionService $service): RedirectResponse
    {
        if ($service->digital_file_path && Storage::disk('local')->exists($service->digital_file_path)) {
            Storage::disk('local')->delete($service->digital_file_path);
        }

        $this->deletePublicStorageFile($service->thumbnail_image);

        $service->delete();

        return back()->with('success', 'Layanan berhasil dihapus dari katalog.');
    }

    protected function deletePublicStorageFile(?string $path): void
    {
        if (! $path) {
            return;
        }

        $relative = str_starts_with($path, 'storage/') ? substr($path, strlen('storage/')) : $path;
        if ($relative !== '' && Storage::disk('public')->exists($relative)) {
            Storage::disk('public')->delete($relative);
        }
    }

    /**
     * Superadmin Settings: Workshop Map Coordinates, Shipping Rates, Payment Rules, & Keuangan Auto-Sync Wallet.
     */
    public function settings(Request $request): Response
    {
        $user = $request->user();

        // Only wallets owned by Superadmin (with explicit visibility info of who can see each wallet)
        $wallets = Wallet::where('user_id', $user->id)
            ->with(['acceptedShares.user:id,name,username,email'])
            ->orderBy('id')
            ->get()
            ->map(fn (Wallet $w) => [
                'id' => $w->id,
                'name' => $w->name,
                'category_label' => $w->category_label,
                'current_balance' => (float) $w->current_balance,
                'shared_with' => $w->acceptedShares->map(fn ($s) => [
                    'name' => $s->user?->name ?? 'Pengguna',
                    'username' => $s->user?->username ?? '-',
                    'role' => $s->role,
                ])->values(),
            ]);

        return Inertia::render('Solution::Admin/Settings', [
            'settings' => $this->settingsService->getSettings(true),
            'wallets' => $wallets,
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'workshop_name' => ['required', 'string', 'max:150'],
            'workshop_address' => ['required', 'string', 'max:500'],
            'workshop_lat' => ['required', 'numeric', 'between:-90,90'],
            'workshop_lng' => ['required', 'numeric', 'between:-180,180'],
            'shipping_base_fee' => ['required', 'numeric', 'min:0'],
            'shipping_base_km' => ['required', 'numeric', 'min:0'],
            'shipping_per_km_fee' => ['required', 'numeric', 'min:0'],
            'shipping_max_km' => ['required', 'numeric', 'min:0'],
            'shipping_free_min_order' => ['required', 'numeric', 'min:0'],
            'roundtrip_multiplier' => ['required', 'numeric', 'min:1', 'max:3'],
            'payment_midtrans_enabled' => ['required', 'boolean'],
            'payment_manual_enabled' => ['required', 'boolean'],
            'payment_cod_enabled' => ['required', 'boolean'],
            'keuangan_sync_enabled' => ['required', 'boolean'],
            'keuangan_wallet_id' => ['nullable', 'integer', 'exists:keuangan_wallets,id'],
            'keuangan_category' => ['required', 'string', 'max:100'],
        ]);

        if ($validated['keuangan_sync_enabled'] && ! empty($validated['keuangan_wallet_id'])) {
            $ownsWallet = Wallet::where('id', $validated['keuangan_wallet_id'])
                ->where('user_id', $request->user()->id)
                ->exists();
            if (! $ownsWallet) {
                return back()->withErrors(['keuangan_wallet_id' => 'Dompet tujuan harus milik akun Superadmin Anda.']);
            }
        }

        WebsiteSetting::set('solution_workshop_name', $validated['workshop_name']);
        WebsiteSetting::set('solution_workshop_address', $validated['workshop_address']);
        WebsiteSetting::set('solution_workshop_lat', $validated['workshop_lat']);
        WebsiteSetting::set('solution_workshop_lng', $validated['workshop_lng']);
        WebsiteSetting::set('solution_shipping_base_fee', $validated['shipping_base_fee']);
        WebsiteSetting::set('solution_shipping_base_km', $validated['shipping_base_km']);
        WebsiteSetting::set('solution_shipping_per_km_fee', $validated['shipping_per_km_fee']);
        WebsiteSetting::set('solution_shipping_max_km', $validated['shipping_max_km']);
        WebsiteSetting::set('solution_shipping_free_min_order', $validated['shipping_free_min_order']);
        WebsiteSetting::set('solution_roundtrip_multiplier', $validated['roundtrip_multiplier']);
        WebsiteSetting::set('solution_payment_midtrans_enabled', $validated['payment_midtrans_enabled'] ? '1' : '0');
        WebsiteSetting::set('solution_payment_manual_enabled', $validated['payment_manual_enabled'] ? '1' : '0');
        WebsiteSetting::set('solution_payment_cod_enabled', $validated['payment_cod_enabled'] ? '1' : '0');
        WebsiteSetting::set('solution_keuangan_sync_enabled', $validated['keuangan_sync_enabled'] ? '1' : '0');
        WebsiteSetting::set('solution_keuangan_wallet_id', $validated['keuangan_wallet_id'] ?? '');
        WebsiteSetting::set('solution_keuangan_category', $validated['keuangan_category']);

        return back()->with('success', 'Pengaturan Sirkelta Solution, tarif ongkir peta, metode bayar, & integrasi Keuangan berhasil disimpan.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateServicePayload(Request $request, ?SolutionService $ignoreService = null): array
    {
        if (is_string($request->input('custom_fields'))) {
            $decoded = json_decode($request->input('custom_fields'), true);
            $request->merge(['custom_fields' => is_array($decoded) ? $decoded : []]);
        }

        if (is_string($request->input('workflow_steps'))) {
            $decodedSteps = json_decode($request->input('workflow_steps'), true);
            $request->merge(['workflow_steps' => is_array($decodedSteps) ? $decodedSteps : []]);
        }

        if ($request->filled('slug')) {
            $cleanedSlug = Str::slug((string) $request->input('slug'));
            $request->merge(['slug' => $cleanedSlug]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'slug' => [
                'nullable',
                'string',
                'max:120',
                'alpha_dash:ascii',
                Rule::unique('solution_services', 'slug')->ignore($ignoreService?->id),
            ],
            'category' => ['required', 'string', 'max:60'],
            'fulfillment_mode' => ['required', 'string', 'in:workshop,onsite,point_to_point,creative,digital_instant'],
            'pricing_mode' => ['required', 'string', 'in:fixed,quote'],
            'base_price' => ['required', 'numeric', 'min:0'],
            'payment_flow' => ['required', 'string', 'in:pay_upfront,pay_after_acc,pay_after_work'],
            'allow_cod' => ['required', 'boolean'],
            'allow_pickup_delivery' => ['required', 'boolean'],
            'allow_dropoff' => ['required', 'boolean'],
            'require_evidence_upload' => ['required', 'boolean'],
            'max_evidence_files' => ['required', 'integer', 'min:1', 'max:10'],
            'description' => ['nullable', 'string', 'max:3000'],
            'thumbnail_icon' => ['required', 'string', 'max:50'],
            'thumbnail_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_thumbnail_image' => ['nullable', 'boolean'],
            'custom_fields' => ['nullable', 'array'],
            'custom_fields.*.key' => ['required_with:custom_fields', 'string', 'max:60'],
            'custom_fields.*.label' => ['required_with:custom_fields', 'string', 'max:120'],
            'custom_fields.*.type' => ['required_with:custom_fields', 'string', 'in:text,textarea,select,checkbox,number,datetime'],
            'custom_fields.*.required' => ['nullable', 'boolean'],
            'custom_fields.*.placeholder' => ['nullable', 'string', 'max:200'],
            'custom_fields.*.options' => ['nullable', 'array'],
            'custom_fields.*.options.*.label' => ['required_with:custom_fields.*.options', 'string', 'max:120'],
            'custom_fields.*.options.*.price_delta' => ['nullable', 'numeric'],
            'workflow_steps' => ['nullable', 'array', 'max:12'],
            'workflow_steps.*' => ['string', 'max:60'],
            'digital_access_url' => ['nullable', 'url', 'max:500'],
            'digital_notes' => ['nullable', 'string', 'max:2000'],
            'digital_file' => ['nullable', 'file', 'mimes:pdf,zip,mp4,epub,png,jpg', 'max:51200'],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        return [
            'name' => $validated['name'],
            'slug' => $validated['slug'] ?? null,
            'category' => $validated['category'],
            'fulfillment_mode' => $validated['fulfillment_mode'],
            'pricing_mode' => $validated['pricing_mode'],
            'base_price' => $validated['base_price'],
            'payment_flow' => $validated['payment_flow'],
            'allow_cod' => (bool) $validated['allow_cod'],
            'allow_pickup_delivery' => (bool) $validated['allow_pickup_delivery'],
            'allow_dropoff' => (bool) $validated['allow_dropoff'],
            'require_evidence_upload' => (bool) $validated['require_evidence_upload'],
            'max_evidence_files' => (int) $validated['max_evidence_files'],
            'description' => $validated['description'] ?? null,
            'thumbnail_icon' => $validated['thumbnail_icon'],
            'custom_fields' => array_values($validated['custom_fields'] ?? []),
            'workflow_steps' => array_values(array_filter(array_map(fn ($s) => trim((string) $s), $validated['workflow_steps'] ?? []))) ?: null,
            'digital_access_url' => $validated['digital_access_url'] ?? null,
            'digital_notes' => $validated['digital_notes'] ?? null,
            'is_active' => (bool) $validated['is_active'],
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ];
    }
}
