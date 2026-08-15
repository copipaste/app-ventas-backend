<?php

namespace App\Http\Resources;

use App\Models\CashClosing;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CashClosing */
class CashClosingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'period_start' => $this->period_start,
            'period_end' => $this->period_end,
            'total_sales' => (float) $this->total_sales,
            'total_expenses' => (float) $this->total_expenses,
            'total_purchases' => (float) $this->total_purchases,
            'net_profit' => (float) $this->net_profit,
            'partners_count' => $this->partners_count,
            'profit_per_partner' => (float) $this->profit_per_partner,
            'notes' => $this->notes,
            'seller_breakdown' => $this->seller_breakdown ?? [],
            'closed_by' => $this->whenLoaded('closer', fn () => [
                'id' => $this->closer->id,
                'name' => $this->closer->name,
            ]),
            'created_at' => $this->created_at,
        ];
    }
}
