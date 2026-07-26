<?php

namespace App\Http\Resources;

use App\Models\Purchase;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Purchase */
class PurchaseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'amount' => (float) $this->amount,
            'purchase_date' => $this->purchase_date,
            'concept' => $this->concept,
            'description' => $this->description,
            'has_receipt' => ! empty($this->receipt_path),
            'responsible' => $this->whenLoaded('responsible', fn () => [
                'id' => $this->responsible->id,
                'name' => $this->responsible->name,
            ]),
            'created_at' => $this->created_at,
        ];
    }
}
