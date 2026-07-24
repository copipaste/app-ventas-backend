<?php

namespace App\Http\Resources;

use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Sale */
class SaleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'price' => (float) $this->price,
            'sale_date' => $this->sale_date,
            'observation' => $this->observation,
            'has_receipt' => ! empty($this->receipt_path),
            'status' => $this->status,
            'cancel_reason' => $this->cancel_reason,
            'cancelled_at' => $this->cancelled_at,
            'digital_link' => $this->whenLoaded('digitalLink', fn () => [
                'id' => $this->digitalLink->id,
                'code' => $this->digitalLink->code,
                'title' => $this->digitalLink->title,
            ]),
            'seller' => $this->whenLoaded('seller', fn () => [
                'id' => $this->seller->id,
                'name' => $this->seller->name,
            ]),
            'cancelled_by' => $this->whenLoaded('canceller', fn () => $this->canceller ? [
                'id' => $this->canceller->id,
                'name' => $this->canceller->name,
            ] : null),
            'created_at' => $this->created_at,
        ];
    }
}
