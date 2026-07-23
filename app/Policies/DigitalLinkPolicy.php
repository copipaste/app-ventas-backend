<?php

namespace App\Policies;

use App\Enums\LinkState;
use App\Models\DigitalLink;
use App\Models\User;

class DigitalLinkPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    /** Un vendedor solo puede ver el detalle de enlaces disponibles o reservados por él mismo. */
    public function view(User $user, DigitalLink $digitalLink): bool
    {
        return $user->isAdmin()
            || $digitalLink->state === LinkState::Available
            || ($digitalLink->state === LinkState::Reserved && $digitalLink->reserved_by === $user->id);
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    /** Cualquiera puede reservar un enlace libre; solo quien ya lo reservó puede renovarlo. */
    public function reserve(User $user, DigitalLink $digitalLink): bool
    {
        return $digitalLink->state === LinkState::Available
            || $digitalLink->isReservationExpired()
            || ($digitalLink->state === LinkState::Reserved && $digitalLink->reserved_by === $user->id);
    }

    public function update(User $user, DigitalLink $digitalLink): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, DigitalLink $digitalLink): bool
    {
        return $user->isAdmin();
    }
}
