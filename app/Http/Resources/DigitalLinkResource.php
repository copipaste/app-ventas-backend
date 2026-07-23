<?php

namespace App\Http\Resources;

use App\Models\DigitalLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\DigitalLink */
class DigitalLinkResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'url' => $this->url,
            'title' => $this->title,
            'state' => $this->state,
            'observation' => $this->observation,
            'created_by' => $this->whenLoaded('creator', fn () => [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ]),
            'sold_by' => $this->whenLoaded('seller', fn () => $this->seller ? [
                'id' => $this->seller->id,
                'name' => $this->seller->name,
            ] : null),
            'sold_at' => $this->sold_at,
            'reserved_by' => $this->whenLoaded('reservedBy', fn () => $this->reservedBy ? [
                'id' => $this->reservedBy->id,
                'name' => $this->reservedBy->name,
            ] : null),
            'reserved_at' => $this->reserved_at,
            'reservation_expires_at' => $this->reserved_at?->addMinutes(DigitalLink::RESERVATION_MINUTES),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
