<?php

namespace App\Models;

use App\Enums\SaleStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Sale extends Model
{
    use HasFactory;

    /** Microsegundos: sale_date debe distinguirse del instante exacto de un cierre de caja. */
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [
        'digital_link_id', 'seller_id', 'price', 'sale_date', 'observation', 'receipt_path',
        'status', 'cancel_reason', 'cancelled_by', 'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'sale_date' => 'datetime',
            'status' => SaleStatus::class,
            'cancelled_at' => 'datetime',
        ];
    }

    public function digitalLink(): BelongsTo
    {
        return $this->belongsTo(DigitalLink::class);
    }

    /** withTrashed: si el vendedor ya fue eliminado, la venta sigue mostrando quién la hizo. */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id')->withTrashed();
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by')->withTrashed();
    }
}
