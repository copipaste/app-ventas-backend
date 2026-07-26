<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\HandlesReceipts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Purchase\StorePurchaseRequest;
use App\Http\Requests\Purchase\UpdatePurchaseRequest;
use App\Http\Resources\PurchaseResource;
use App\Models\Purchase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PurchaseController extends Controller
{
    use HandlesReceipts;

    public function index(Request $request)
    {
        $this->authorize('viewAny', Purchase::class);

        $query = Purchase::with('responsible');

        if ($search = $request->query('search')) {
            $term = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(concept) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$term])
                    ->orWhereHas('responsible', fn ($u) => $u->whereRaw('LOWER(name) LIKE ?', [$term]));
            });
        }

        return PurchaseResource::collection($query->orderByDesc('purchase_date')->paginate(20));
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

    public function update(UpdatePurchaseRequest $request, Purchase $purchase)
    {
        $this->authorize('update', $purchase);

        $purchase->update($request->validated());

        return new PurchaseResource($purchase->load('responsible'));
    }

    public function destroy(Request $request, Purchase $purchase)
    {
        $this->authorize('delete', $purchase);

        if ($purchase->receipt_path) {
            Storage::disk(config('filesystems.default'))->delete($purchase->receipt_path);
        }

        $purchase->delete();

        return response()->noContent();
    }

    public function receipt(Request $request, Purchase $purchase)
    {
        $this->authorize('view', $purchase);

        return $this->streamReceipt($purchase->receipt_path);
    }
}
