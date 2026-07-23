<?php

namespace App\Actions;

use App\Enums\LinkState;
use App\Models\DigitalLink;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReserveLinkAction
{
    public function execute(DigitalLink $link, User $seller): DigitalLink
    {
        return DB::transaction(function () use ($link, $seller) {
            $freshLink = DigitalLink::whereKey($link->id)->lockForUpdate()->firstOrFail();

            if ($freshLink->isReservationExpired()) {
                $freshLink->forceFill([
                    'state' => LinkState::Available,
                    'reserved_by' => null,
                    'reserved_at' => null,
                ]);
            }

            if ($freshLink->state === LinkState::Reserved && $freshLink->reserved_by !== $seller->id) {
                abort(409, 'Este enlace ya fue reservado por otro vendedor.');
            }

            if ($freshLink->state !== LinkState::Available && $freshLink->state !== LinkState::Reserved) {
                abort(409, 'Este enlace ya no está disponible.');
            }

            $freshLink->forceFill([
                'state' => LinkState::Reserved,
                'reserved_by' => $seller->id,
                'reserved_at' => now(),
            ])->save();

            return $freshLink;
        });
    }
}
