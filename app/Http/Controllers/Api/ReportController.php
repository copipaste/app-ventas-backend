<?php

namespace App\Http\Controllers\Api;

use App\Enums\SaleStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ExpenseResource;
use App\Http\Resources\SaleResource;
use App\Models\Expense;
use App\Models\Sale;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function sales(Request $request)
    {
        $user = $request->user();
        $query = Sale::with(['digitalLink', 'seller'])->where('status', SaleStatus::Completed);

        if (! $user->isAdmin()) {
            $query->where('seller_id', $user->id);
        }

        $this->applyDateRange($query, 'sale_date', $request);

        $sales = $query->orderByDesc('sale_date')->get();

        return response()->json([
            'sales' => SaleResource::collection($sales),
            'total' => (float) $sales->sum('price'),
        ]);
    }

    public function expenses(Request $request)
    {
        $user = $request->user();
        $query = Expense::with('user');

        if (! $user->isAdmin()) {
            $query->where('user_id', $user->id);
        }

        $this->applyDateRange($query, 'expense_date', $request);

        $expenses = $query->orderByDesc('expense_date')->get();

        return response()->json([
            'expenses' => ExpenseResource::collection($expenses),
            'total' => (float) $expenses->sum('amount'),
        ]);
    }

    private function applyDateRange(Builder $query, string $column, Request $request): void
    {
        if ($from = $request->query('from')) {
            $query->whereDate($column, '>=', $from);
        }

        if ($to = $request->query('to')) {
            $query->whereDate($column, '<=', $to);
        }
    }
}
