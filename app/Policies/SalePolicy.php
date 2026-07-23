<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\User;

class SalePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    /** Un vendedor solo puede ver sus propias ventas. */
    public function view(User $user, Sale $sale): bool
    {
        return $user->isAdmin() || $sale->seller_id === $user->id;
    }

    public function cancel(User $user, Sale $sale): bool
    {
        return $user->isAdmin();
    }
}
