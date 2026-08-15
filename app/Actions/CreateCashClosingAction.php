<?php

namespace App\Actions;

use App\Enums\SaleStatus;
use App\Models\CashClosing;
use App\Models\Expense;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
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
            $activeUsers = User::where('is_active', true)->get();
            $partnersCount = max(1, $activeUsers->count());

            return CashClosing::create([
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'total_sales' => $totalSales,
                'total_expenses' => $totalExpenses,
                'total_purchases' => $totalPurchases,
                'net_profit' => $netProfit,
                'partners_count' => $partnersCount,
                'profit_per_partner' => round($netProfit / $partnersCount, 2),
                'seller_breakdown' => $this->sellerBreakdown($activeUsers, $periodStart, $periodEnd, $netProfit, $partnersCount),
                'closed_by' => $admin->id,
                'notes' => $notes,
            ]);
        });
    }

    /**
     * Calcula ventas, gastos, compras y caja esperada por cada usuario activo.
     * Incluye al administrador ya que también vende y participa del reparto.
     */
    private function sellerBreakdown(
        Collection $users,
        Carbon $periodStart,
        Carbon $periodEnd,
        float $netProfit,
        int $partnersCount,
    ): array {
        $profitShare = round($netProfit / $partnersCount, 2);

        return $users->map(function (User $user) use ($periodStart, $periodEnd, $profitShare) {
            $sales = (float) Sale::where('seller_id', $user->id)
                ->where('status', SaleStatus::Completed)
                ->whereBetween('sale_date', [
                    $periodStart->format('Y-m-d H:i:s.u'),
                    $periodEnd->format('Y-m-d H:i:s.u'),
                ])->sum('price');

            $expenses = (float) Expense::where('user_id', $user->id)
                ->whereBetween('expense_date', [$periodStart->toDateString(), $periodEnd->toDateString()])
                ->sum('amount');

            $purchases = (float) Purchase::where('responsible_user_id', $user->id)
                ->whereBetween('purchase_date', [$periodStart->toDateString(), $periodEnd->toDateString()])
                ->sum('amount');

            // Lo que físicamente debería tener en su caja
            $cashBalance = round($sales - $expenses - $purchases, 2);

            return [
                'user_id' => $user->id,
                'name' => $user->name,
                'role' => $user->role,
                'sales' => $sales,
                'expenses' => $expenses,
                'purchases' => $purchases,
                'cash_balance' => $cashBalance,
                'profit_share' => $profitShare,
            ];
        })->sortByDesc('sales')->values()->all();
    }

    /**
     * Devuelve un preview del desglose sin cerrar la caja.
     * Usa el mismo cálculo que execute() pero sin persistir.
     */
    public function preview(): array
    {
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
        $activeUsers = User::where('is_active', true)->get();
        $partnersCount = max(1, $activeUsers->count());

        return [
            'period_start' => $periodStart->toDateString(),
            'total_sales' => $totalSales,
            'total_expenses' => $totalExpenses,
            'total_purchases' => $totalPurchases,
            'net_profit' => $netProfit,
            'partners_count' => $partnersCount,
            'profit_per_partner' => round($netProfit / $partnersCount, 2),
            'sellers' => $this->sellerBreakdown($activeUsers, $periodStart, $periodEnd, $netProfit, $partnersCount),
        ];
    }

    /**
     * Desde el instante exacto del último cierre, o desde la actividad más antigua si
     * nunca se cerró caja. Las ventas tienen hora exacta y particionan sin ambigüedad;
     * gastos/compras solo tienen fecha, así que ese corte se compara a nivel de día.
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
