<?php

namespace Modules\Solution\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SolutionOrderMessage extends Model
{
    use HasFactory;

    protected $table = 'solution_order_messages';

    protected $fillable = [
        'order_id',
        'sender_id',
        'sender_role',
        'message_type',
        'message',
        'attachment_path',
        'attachment_type',
        'metadata',
        'is_read',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'is_read' => 'boolean',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SolutionOrder::class, 'order_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }
}
