<?php

namespace App\Actions;

use App\Enums\LinkState;
use App\Enums\SaleStatus;
use App\Models\AuditLog;
use App\Models\DigitalLink;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CancelSaleAction
{
    public function execute(Sale $sale, User $admin, string $reason): Sale
    {
        return DB::transaction(function () use ($sale, $admin, $reason) {
            $freshSale = Sale::whereKey($sale->id)->lockForUpdate()->firstOrFail();

            if ($freshSale->status === SaleStatus::Cancelled) {
                abort(409, 'Esta venta ya fue anulada.');
            }

            $freshSale->forceFill([
                'status' => SaleStatus::Cancelled,
                'cancel_reason' => $reason,
                'cancelled_by' => $admin->id,
                'cancelled_at' => now(),
            ])->save();

            DigitalLink::whereKey($freshSale->digital_link_id)->update([
                'state' => LinkState::Available,
                'sold_by' => null,
                'sold_at' => null,
            ]);

            AuditLog::create([
                'user_id' => $admin->id,
                'action' => 'sale.cancelled',
                'auditable_type' => Sale::class,
                'auditable_id' => $freshSale->id,
                'ip_address' => request()->ip(),
                'created_at' => now(),
            ]);

            return $freshSale;
        });
    }
}
