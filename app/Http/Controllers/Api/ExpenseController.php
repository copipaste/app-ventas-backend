<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\HandlesReceipts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expense\StoreExpenseRequest;
use App\Http\Requests\Expense\UpdateExpenseRequest;
use App\Http\Resources\ExpenseResource;
use App\Models\Expense;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ExpenseController extends Controller
{
    use HandlesReceipts;

    public function index(Request $request)
    {
        $user = $request->user();
        $query = Expense::with('user');

        if ($user->isAdmin()) {
            if ($request->boolean('mine')) {
                $query->where('user_id', $user->id);
            }
        } else {
            $query->where('user_id', $user->id);
        }

        if ($from = $request->query('from')) {
            $query->whereDate('expense_date', '>=', $from);
        }

        if ($to = $request->query('to')) {
            $query->whereDate('expense_date', '<=', $to);
        }

        if ($search = $request->query('search')) {
            $term = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(concept) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$term])
                    ->orWhereHas('user', fn ($u) => $u->whereRaw('LOWER(name) LIKE ?', [$term]));
            });
        }

        return ExpenseResource::collection($query->orderByDesc('expense_date')->paginate(20));
    }

    public function store(StoreExpenseRequest $request)
    {
        $data = $request->validated();
        $user = $request->user();

        $expense = Expense::create([
            'user_id' => $user->id,
            'amount' => $data['amount'],
            'expense_date' => $data['expense_date'],
            'concept' => $data['concept'],
            'description' => $data['description'] ?? null,
            'receipt_path' => $request->hasFile('receipt') ? $this->storeReceipt($request->file('receipt'), 'receipts/expenses') : null,
            'created_by' => $user->id,
        ]);

        return response()->json(new ExpenseResource($expense->load('user')), 201);
    }

    public function update(UpdateExpenseRequest $request, Expense $expense)
    {
        $this->authorize('update', $expense);

        $expense->update($request->validated());

        return new ExpenseResource($expense->load('user'));
    }

    public function destroy(Request $request, Expense $expense)
    {
        $this->authorize('delete', $expense);

        if ($expense->receipt_path) {
            Storage::disk(config('filesystems.default'))->delete($expense->receipt_path);
        }

        $expense->delete();

        return response()->noContent();
    }

    public function receipt(Request $request, Expense $expense)
    {
        $this->authorize('view', $expense);

        return $this->streamReceipt($expense->receipt_path);
    }
}
