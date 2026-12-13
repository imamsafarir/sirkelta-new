<?php

namespace Modules\Solution\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class SolutionOrder extends Model
{
    use HasFactory;

    protected $table = 'solution_orders';

    protected $fillable = [
        'order_number',
        'user_id',
        'service_id',
        'service_name',
        'fulfillment_mode',
        'workflow_steps',
        'current_step_index',
        'logistics_choice',
        'pricing_mode',
        'payment_flow',
        'status',
        'payment_status',
        'payment_method',
        'payment_proof_path',
        'midtrans_order_id',
        'midtrans_snap_token',
        'paid_at',
        'keuangan_transaction_id',
        'customer_phone',
        'customer_notes',
        'form_answers',
        'evidence_files',
        'pickup_lat',
        'pickup_lng',
        'pickup_address',
        'dropoff_lat',
        'dropoff_lng',
        'dropoff_address',
        'distance_km',
        'base_price',
        'addons_amount',
        'admin_adjustment_amount',
        'shipping_fee',
        'total_amount',
        'admin_notes',
        'follow_up_plan',
        'deliverable_files',
        'deliverable_url',
        'approved_by',
        'approved_at',
        'completed_at',
        'form_requested_at',
        'form_submitted_at',
        'payment_requested_at',
        'chat_closed_at',
        'rating',
        'review_comment',
        'rated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'workflow_steps' => 'array',
            'current_step_index' => 'integer',
            'form_answers' => 'array',
            'evidence_files' => 'array',
            'deliverable_files' => 'array',
            'pickup_lat' => 'float',
            'pickup_lng' => 'float',
            'dropoff_lat' => 'float',
            'dropoff_lng' => 'float',
            'distance_km' => 'decimal:2',
            'base_price' => 'decimal:2',
            'addons_amount' => 'decimal:2',
            'admin_adjustment_amount' => 'decimal:2',
            'shipping_fee' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'approved_at' => 'datetime',
            'completed_at' => 'datetime',
            'form_requested_at' => 'datetime',
            'form_submitted_at' => 'datetime',
            'payment_requested_at' => 'datetime',
            'chat_closed_at' => 'datetime',
            'rating' => 'integer',
            'rated_at' => 'datetime',
        ];
    }

    public static function generateOrderNumber(): string
    {
        do {
            $candidate = 'SOL-'.now()->format('Ymd').'-'.strtoupper(Str::random(5));
        } while (self::where('order_number', $candidate)->exists());

        return $candidate;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(SolutionService::class, 'service_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SolutionOrderMessage::class, 'order_id')->orderBy('id');
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(SolutionOrderMessage::class, 'order_id')->latestOfMany('id');
    }

    public function latestHumanMessage(): HasOne
    {
        return $this->hasOne(SolutionOrderMessage::class, 'order_id')
            ->ofMany(['id' => 'max'], fn ($query) => $query->whereIn('sender_role', ['customer', 'admin']));
    }

    /**
     * Resolve the ordered workflow steps for this order (snapshot or service default).
     *
     * @return array<int, string>
     */
    public function resolvedWorkflowSteps(): array
    {
        $steps = is_array($this->workflow_steps)
            ? array_values(array_filter(array_map(fn ($s) => trim((string) $s), $this->workflow_steps)))
            : [];

        if (count($steps) > 0) {
            return $steps;
        }

        return SolutionService::defaultWorkflowSteps($this->fulfillment_mode, $this->pricing_mode);
    }

    /**
     * Determine whether the customer is currently allowed to trigger payment.
     */
    public function canCustomerPay(): bool
    {
        if ($this->payment_status !== 'unpaid') {
            return false;
        }

        if (in_array($this->status, ['cancelled', 'revision_needed', 'completed'], true)) {
            return false;
        }

        if ((float) $this->total_amount <= 0) {
            return false;
        }

        // Flexible billing: Admin explicitly pushed a payment bill into the chat at any stage
        if ($this->payment_requested_at !== null) {
            return true;
        }

        return match ($this->payment_flow) {
            'pay_upfront' => true,
            'pay_after_work' => in_array($this->status, ['ready', 'approved'], true) && $this->approved_at !== null && $this->status === 'ready',
            default => in_array($this->status, ['approved', 'in_progress', 'ready'], true),
        };
    }

    /**
     * Determine whether digital deliverables / ebook downloads are unlocked for the customer.
     */
    public function canCustomerAccessDeliverables(): bool
    {
        if (in_array($this->fulfillment_mode, ['digital_instant', 'creative'], true)) {
            return $this->payment_status === 'paid';
        }

        return true;
    }

    /**
     * Determine whether the customer can submit a 1-5 star rating for this completed order.
     */
    public function canCustomerRate(): bool
    {
        return $this->status === 'completed' && $this->rating === null;
    }

    /**
     * Determine whether the realtime transaction chat is closed/locked.
     */
    public function isChatClosed(): bool
    {
        return $this->chat_closed_at !== null || in_array($this->status, ['completed', 'cancelled'], true);
    }

    /**
     * Determine whether the customer can click "Selesai" to finish the order and close realtime chat.
     */
    public function canCustomerComplete(): bool
    {
        if ($this->isChatClosed()) {
            return false;
        }

        return in_array($this->payment_status, ['paid', 'cod_pending'], true)
            && in_array($this->status, ['approved', 'in_progress', 'ready'], true);
    }

    /**
     * Determine whether the customer currently has a pending order form sent by Admin to fill inside chat.
     */
    public function canCustomerSubmitInlineForm(): bool
    {
        return ! $this->isChatClosed()
            && $this->form_requested_at !== null
            && $this->form_submitted_at === null;
    }
}
