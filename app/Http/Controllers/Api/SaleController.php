<?php

namespace App\Http\Controllers\Api;

use App\Actions\CancelSaleAction;
use App\Http\Controllers\Concerns\HandlesReceipts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sale\CancelSaleRequest;
use App\Http\Resources\SaleResource;
use App\Models\Sale;
use Illuminate\Http\Request;

class SaleController extends Controller
{
    use HandlesReceipts;

    public function index(Request $request)
    {
        $user = $request->user();
        $query = Sale::with(['digitalLink', 'seller', 'canceller']);

        if ($user->isAdmin()) {
            if ($request->boolean('mine')) {
                $query->where('seller_id', $user->id);
            }
        } else {
            $query->where('seller_id', $user->id);
        }

        if ($from = $request->query('from')) {
            $query->whereDate('sale_date', '>=', $from);
        }

        if ($to = $request->query('to')) {
            $query->whereDate('sale_date', '<=', $to);
        }

        if ($search = $request->query('search')) {
            $term = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($term, $search) {
                $q->whereRaw('LOWER(observation) LIKE ?', [$term])
                    ->orWhereHas('seller', fn ($u) => $u->whereRaw('LOWER(name) LIKE ?', [$term]))
                    ->orWhereHas('digitalLink', function ($l) use ($term, $search) {
                        $l->whereRaw('LOWER(url) LIKE ?', [$term])->orWhereRaw('LOWER(title) LIKE ?', [$term]);

                        if (preg_match('/(\d+)/', $search, $matches)) {
                            $l->orWhere('id', (int) $matches[1]);
                        }
                    });
            });
        }

        return SaleResource::collection($query->orderByDesc('sale_date')->paginate(20));
    }

    public function show(Request $request, Sale $sale)
    {
        $this->authorize('view', $sale);

        return new SaleResource($sale->load(['digitalLink', 'seller', 'canceller']));
    }

    public function cancel(CancelSaleRequest $request, Sale $sale, CancelSaleAction $action)
    {
        $this->authorize('cancel', $sale);

        $cancelled = $action->execute($sale, $request->user(), $request->validated()['reason']);

        return new SaleResource($cancelled->load(['digitalLink', 'seller', 'canceller']));
    }

    public function receipt(Request $request, Sale $sale)
    {
        $this->authorize('view', $sale);

        return $this->streamReceipt($sale->receipt_path);
    }
}
