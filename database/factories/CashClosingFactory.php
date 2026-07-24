<?php

namespace Database\Factories;

use App\Models\CashClosing;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashClosing>
 */
class CashClosingFactory extends Factory
{
    public function definition(): array
    {
        $totalSales = fake()->randomFloat(2, 100, 1000);
        $totalExpenses = fake()->randomFloat(2, 10, 100);
        $totalPurchases = fake()->randomFloat(2, 10, 100);
        $netProfit = $totalSales - $totalExpenses - $totalPurchases;

        return [
            'period_start' => now()->subWeek(),
            'period_end' => now(),
            'total_sales' => $totalSales,
            'total_expenses' => $totalExpenses,
            'total_purchases' => $totalPurchases,
            'net_profit' => $netProfit,
            'partners_count' => 3,
            'profit_per_partner' => round($netProfit / 3, 2),
            'closed_by' => User::factory()->admin(),
        ];
    }
}
