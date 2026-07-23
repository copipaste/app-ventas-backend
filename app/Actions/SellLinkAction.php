<?php

namespace App\Actions;

use App\Enums\LinkState;
use App\Enums\SaleStatus;
use App\Models\AuditLog;
use App\Models\DigitalLink;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SellLinkAction
{
    public function execute(DigitalLink $link, User $seller, float $price, ?string $observation): Sale
    {
        return DB::transaction(function () use ($link, $seller, $price, $observation) {
            $freshLink = DigitalLink::whereKey($link->id)->lockForUpdate()->firstOrFail();

            if ($freshLink->isReservationExpired()) {
                $freshLink->forceFill([
                    'state' => LinkState::Available,
                    'reserved_by' => null,
                    'reserved_at' => null,
                ]);
            }

            $reservedByMe = $freshLink->state === LinkState::Reserved && $freshLink->reserved_by === $seller->id;

            if ($freshLink->state !== LinkState::Available && ! $reservedByMe) {
                abort(409, $freshLink->state === LinkState::Reserved
                    ? 'Este enlace está reservado por otro vendedor.'
                    : 'Este enlace ya no está disponible.');
            }

            $sale = Sale::create([
                'digital_link_id' => $freshLink->id,
                'seller_id' => $seller->id,
                'price' => $price,
                'sale_date' => now(),
                'observation' => $observation,
                'status' => SaleStatus::Completed,
            ]);

            $freshLink->forceFill([
                'state' => LinkState::Sold,
                'sold_by' => $seller->id,
                'sold_at' => now(),
                'reserved_by' => null,
                'reserved_at' => null,
            ])->save();

            AuditLog::create([
                'user_id' => $seller->id,
                'action' => 'sale.completed',
                'auditable_type' => Sale::class,
                'auditable_id' => $sale->id,
                'ip_address' => request()->ip(),
                'created_at' => now(),
            ]);

            return $sale;
        });
    }
}
