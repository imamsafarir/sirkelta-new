<?php

namespace Modules\Solution\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Solution\Models\SolutionOrder;
use Modules\Solution\Models\SolutionOrderMessage;

class OrderChatController extends Controller
{
    /**
     * Poll live chat messages & latest order status snapshot in real-time.
     */
    public function index(Request $request, SolutionOrder $order): JsonResponse
    {
        $user = $request->user();
        $isManager = $user->hasAnyRole(['superadmin', 'admin_solution']);

        abort_unless($order->user_id === $user->id || $isManager, 403);

        $viewerIsAdminMode = $isManager && ($request->boolean('as_admin') || $order->user_id !== $user->id);

        if ($viewerIsAdminMode) {
            $order->messages()
                ->where('sender_role', 'customer')
                ->where('is_read', false)
                ->update(['is_read' => true]);
        } else {
            $order->messages()
                ->where('sender_role', 'admin')
                ->where('is_read', false)
                ->update(['is_read' => true]);
        }

        $messages = $order->messages()
            ->with('sender:id,name')
            ->get()
            ->map(fn (SolutionOrderMessage $m) => [
                'id' => $m->id,
                'sender_role' => $m->sender_role,
                'message_type' => $m->message_type ?? 'text',
                'sender_name' => $m->sender?->name ?? ($m->sender_role === 'system' ? 'Sistem Sirkelta' : 'Pengguna'),
                'message' => $m->message,
                'attachment_path' => $m->attachment_path ? asset($m->attachment_path) : null,
                'attachment_type' => $m->attachment_type,
                'metadata' => $m->metadata,
                'created_at' => $m->created_at?->format('H:i · d M'),
            ]);

        return response()->json([
            'messages' => $messages,
            'order_snapshot' => [
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'total_amount' => (float) $order->total_amount,
                'base_price' => (float) $order->base_price,
                'admin_adjustment_amount' => (float) $order->admin_adjustment_amount,
                'shipping_fee' => (float) $order->shipping_fee,
                'admin_notes' => $order->admin_notes,
                'follow_up_plan' => $order->follow_up_plan,
                'can_pay' => $order->canCustomerPay(),
                'can_access_deliverables' => $order->canCustomerAccessDeliverables(),
                'is_chat_closed' => $order->isChatClosed(),
                'can_complete' => $order->canCustomerComplete(),
                'can_submit_form' => $order->canCustomerSubmitInlineForm(),
                'can_rate' => $order->canCustomerRate(),
                'rating' => $order->rating,
                'workflow_steps' => $order->resolvedWorkflowSteps(),
                'current_step_index' => $order->status === 'completed'
                    ? count($order->resolvedWorkflowSteps())
                    : (int) $order->current_step_index,
                'form_requested_at' => $order->form_requested_at?->format('d M Y, H:i'),
                'form_submitted_at' => $order->form_submitted_at?->format('d M Y, H:i'),
            ],
        ]);
    }

    /**
     * Send a new live chat message (text and/or image/file attachment) on an order.
     */
    public function store(Request $request, SolutionOrder $order): JsonResponse
    {
        $user = $request->user();
        $isManager = $user->hasAnyRole(['superadmin', 'admin_solution']);

        abort_unless($order->user_id === $user->id || $isManager, 403);

        if ($order->isChatClosed()) {
            return response()->json([
                'message' => 'Ruang chat realtime telah ditutup karena pesanan selesai.',
            ], 422);
        }

        $validated = $request->validate([
            'message' => ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf,zip', 'max:10240'],
            'as_admin' => ['nullable', 'boolean'],
        ]);

        $cleanText = trim((string) ($validated['message'] ?? ''));
        if ($cleanText === '' && ! $request->hasFile('attachment')) {
            return response()->json(['message' => 'Pesan atau lampiran tidak boleh kosong.'], 422);
        }

        $attachmentPath = null;
        $attachmentType = null;

        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $mime = (string) $file->getMimeType();
            $attachmentType = str_starts_with($mime, 'image/') ? 'image' : 'file';
            $stored = $file->store('solution_chat', 'public');
            $attachmentPath = 'storage/'.$stored;
        }

        $senderRole = ($isManager && ($request->boolean('as_admin') || $order->user_id !== $user->id))
            ? 'admin'
            : 'customer';

        $msg = SolutionOrderMessage::create([
            'order_id' => $order->id,
            'sender_id' => $user->id,
            'sender_role' => $senderRole,
            'message_type' => 'text',
            'message' => $cleanText !== '' ? $cleanText : null,
            'attachment_path' => $attachmentPath,
            'attachment_type' => $attachmentType,
            'is_read' => false,
        ]);

        $order->touch();

        return response()->json([
            'success' => true,
            'message' => [
                'id' => $msg->id,
                'sender_role' => $msg->sender_role,
                'message_type' => $msg->message_type ?? 'text',
                'sender_name' => $user->name,
                'message' => $msg->message,
                'attachment_path' => $msg->attachment_path ? asset($msg->attachment_path) : null,
                'attachment_type' => $msg->attachment_type,
                'metadata' => $msg->metadata,
                'created_at' => $msg->created_at?->format('H:i · d M'),
            ],
        ]);
    }
}
