<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\HandlesReceipts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Purchase\StorePurchaseRequest;
use App\Http\Resources\PurchaseResource;
use App\Models\Purchase;
use Illuminate\Http\Request;

class PurchaseController extends Controller
{
    use HandlesReceipts;

    public function index(Request $request)
    {
        $this->authorize('viewAny', Purchase::class);

        return PurchaseResource::collection(
            Purchase::with('responsible')->orderByDesc('purchase_date')->get()
        );
    }

    public function store(StorePurchaseRequest $request)
    {
        $this->authorize('create', Purchase::class);

        $data = $request->validated();

        $purchase = Purchase::create([
            'amount' => $data['amount'],
            'purchase_date' => $data['purchase_date'],
            'concept' => $data['concept'],
            'description' => $data['description'] ?? null,
            'responsible_user_id' => $data['responsible_user_id'],
            'receipt_path' => $request->hasFile('receipt') ? $this->storeReceipt($request->file('receipt'), 'receipts/purchases') : null,
        ]);

        return response()->json(new PurchaseResource($purchase->load('responsible')), 201);
    }

    public function receipt(Request $request, Purchase $purchase)
    {
        $this->authorize('view', $purchase);

        return $this->streamReceipt($purchase->receipt_path);
    }
}
