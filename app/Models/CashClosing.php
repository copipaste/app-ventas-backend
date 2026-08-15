<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashClosing extends Model
{
    use HasFactory;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [
        'period_start', 'period_end', 'total_sales', 'total_expenses', 'total_purchases',
        'net_profit', 'partners_count', 'profit_per_partner', 'seller_breakdown', 'closed_by', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'datetime',
            'period_end' => 'datetime',
            'total_sales' => 'decimal:2',
            'total_expenses' => 'decimal:2',
            'total_purchases' => 'decimal:2',
            'net_profit' => 'decimal:2',
            'profit_per_partner' => 'decimal:2',
            'seller_breakdown' => 'array',
        ];
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by')->withTrashed();
    }
}
