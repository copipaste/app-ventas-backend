<?php

namespace App\Models;

use App\Enums\GeminiOrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GeminiOrder extends Model
{
    protected $fillable = [
        'task_ids',
        'quantity',
        'status',
        'links_created',
        'error_message',
        'requested_by',
    ];

    protected function casts(): array
    {
        return [
            'task_ids' => 'array',
            'status' => GeminiOrderStatus::class,
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
