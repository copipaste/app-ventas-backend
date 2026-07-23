<?php

namespace App\Http\Controllers\Api;

use App\Enums\LinkState;
use App\Enums\SaleStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ExpenseResource;
use App\Http\Resources\SaleResource;
use App\Models\DigitalLink;
use App\Models\Expense;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $summary = $this->userSummary($user->id);

        if (! $user->isAdmin()) {
            return response()->json($summary);
        }

        $totalIncome = (float) Sale::where('status', SaleStatus::Completed)->sum('price');
        $totalExpenses = (float) Expense::sum('amount');
        $totalPurchases = (float) Purchase::sum('amount');
        $estimatedProfit = $totalIncome - $totalExpenses - $totalPurchases;
        $partnersCount = max(1, User::where('is_active', true)->count());

        return response()->json([
            'available_links_count' => DigitalLink::where('state', LinkState::Available)->count(),
            'sold_links_count' => DigitalLink::where('state', LinkState::Sold)->count(),
            'total_sold_today' => (float) Sale::where('status', SaleStatus::Completed)
                ->whereDate('sale_date', now()->toDateString())->sum('price'),
            'total_sold_week' => (float) Sale::where('status', SaleStatus::Completed)
                ->whereBetween('sale_date', [now()->startOfWeek(), now()->endOfWeek()])->sum('price'),
            'total_sold_month' => (float) Sale::where('status', SaleStatus::Completed)
                ->whereBetween('sale_date', [now()->startOfMonth(), now()->endOfMonth()])->sum('price'),
            'sales_by_seller' => $this->salesBySeller(),
            'expenses_by_person' => $this->expensesByPerson(),
            'total_expenses' => $totalExpenses,
            'total_purchases' => $totalPurchases,
            'estimated_profit' => $estimatedProfit,
            'profit_per_partner' => round($estimatedProfit / $partnersCount, 2),
            'recent_sales' => SaleResource::collection(
                Sale::with(['digitalLink', 'seller'])->orderByDesc('sale_date')->limit(5)->get()
            ),
            'recent_expenses' => ExpenseResource::collection(
                Expense::with('user')->orderByDesc('expense_date')->limit(5)->get()
            ),
            'my_summary' => $summary,
        ]);
    }

    private function userSummary(int $userId): array
    {
        $completed = Sale::where('status', SaleStatus::Completed)->where('seller_id', $userId);

        $totalIncome = (float) Sale::where('status', SaleStatus::Completed)->sum('price');
        $totalExpenses = (float) Expense::sum('amount');
        $totalPurchases = (float) Purchase::sum('amount');
        $estimatedProfit = $totalIncome - $totalExpenses - $totalPurchases;
        $partnersCount = max(1, User::where('is_active', true)->count());

        return [
            'my_sales_today' => (float) (clone $completed)->whereDate('sale_date', now()->toDateString())->sum('price'),
            'my_sales_month' => (float) (clone $completed)->whereBetween('sale_date', [now()->startOfMonth(), now()->endOfMonth()])->sum('price'),
            'my_total_sold' => (float) (clone $completed)->sum('price'),
            'my_expenses_total' => (float) Expense::where('user_id', $userId)->sum('amount'),
            'my_estimated_balance' => round($estimatedProfit / $partnersCount, 2),
            'my_recent_sales' => SaleResource::collection(
                Sale::with(['digitalLink', 'seller'])->where('seller_id', $userId)->orderByDesc('sale_date')->limit(5)->get()
            ),
        ];
    }

    private function salesBySeller(): array
    {
        return Sale::query()
            ->join('users', 'users.id', '=', 'sales.seller_id')
            ->where('sales.status', SaleStatus::Completed->value)
            ->selectRaw('users.id as seller_id, users.name as seller_name, SUM(sales.price) as total, COUNT(*) as count')
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'seller' => ['id' => $row->seller_id, 'name' => $row->seller_name],
                'total' => (float) $row->total,
                'count' => (int) $row->count,
            ])
            ->all();
    }

    private function expensesByPerson(): array
    {
        return Expense::query()
            ->join('users', 'users.id', '=', 'expenses.user_id')
            ->selectRaw('users.id as user_id, users.name as user_name, SUM(expenses.amount) as total')
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'user' => ['id' => $row->user_id, 'name' => $row->user_name],
                'total' => (float) $row->total,
            ])
            ->all();
    }
}
