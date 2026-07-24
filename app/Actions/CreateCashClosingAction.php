<?php

namespace App\Actions;

use App\Enums\SaleStatus;
use App\Models\CashClosing;
use App\Models\Expense;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CreateCashClosingAction
{
    public function execute(User $admin, ?string $notes): CashClosing
    {
        return DB::transaction(function () use ($admin, $notes) {
            $periodStart = $this->periodStart();
            $periodEnd = now();

            $totalSales = (float) Sale::where('status', SaleStatus::Completed)
                ->whereBetween('sale_date', [
                    $periodStart->format('Y-m-d H:i:s.u'),
                    $periodEnd->format('Y-m-d H:i:s.u'),
                ])->sum('price');
            $totalExpenses = (float) Expense::whereBetween('expense_date', [$periodStart->toDateString(), $periodEnd->toDateString()])->sum('amount');
            $totalPurchases = (float) Purchase::whereBetween('purchase_date', [$periodStart->toDateString(), $periodEnd->toDateString()])->sum('amount');
            $netProfit = $totalSales - $totalExpenses - $totalPurchases;
            $partnersCount = max(1, User::where('is_active', true)->count());

            return CashClosing::create([
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'total_sales' => $totalSales,
                'total_expenses' => $totalExpenses,
                'total_purchases' => $totalPurchases,
                'net_profit' => $netProfit,
                'partners_count' => $partnersCount,
                'profit_per_partner' => round($netProfit / $partnersCount, 2),
                'closed_by' => $admin->id,
                'notes' => $notes,
            ]);
        });
    }

    /**
     * Desde el instante exacto del último cierre, o desde la actividad más antigua si
     * nunca se cerró caja. Las ventas tienen hora exacta y particionan sin ambigüedad;
     * gastos/compras solo tienen fecha, así que ese corte se compara a nivel de día
     * (cerrar más de una vez el mismo día puede duplicar/perder un gasto de ese día).
     */
    public static function periodStart(): Carbon
    {
        $lastClosing = CashClosing::max('period_end');

        if ($lastClosing) {
            return Carbon::parse($lastClosing);
        }

        $earliest = collect([
            Sale::min('sale_date'),
            Expense::min('expense_date'),
            Purchase::min('purchase_date'),
        ])->filter()->map(fn ($date) => Carbon::parse($date))->min();

        return $earliest ?? now();
    }
}
