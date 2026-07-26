<?php

namespace App\Http\Controllers\Api;

use App\Actions\ReserveLinkAction;
use App\Actions\SellLinkAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Link\SellLinkRequest;
use App\Http\Requests\Link\StoreLinkRequest;
use App\Http\Requests\Link\UpdateLinkRequest;
use App\Http\Resources\DigitalLinkResource;
use App\Http\Resources\SaleResource;
use App\Models\AuditLog;
use App\Models\DigitalLink;
use Illuminate\Http\Request;

class LinkController extends Controller
{
    public function index(Request $request)
    {
        DigitalLink::releaseExpiredReservations();

        $query = DigitalLink::with(['creator', 'seller', 'reservedBy']);

        if ($request->user()->isAdmin()) {
            if ($state = $request->query('state')) {
                $query->where('state', $state);
            }
        } else {
            $query->visibleTo($request->user());
        }

        if ($search = $request->query('search')) {
            $term = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($term, $search) {
                $q->whereRaw('LOWER(url) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(title) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(observation) LIKE ?', [$term]);

                if (preg_match('/(\d+)/', $search, $matches)) {
                    $q->orWhere('id', (int) $matches[1]);
                }
            });
        }

        return DigitalLinkResource::collection($query->orderByDesc('id')->paginate(20));
    }

    public function store(StoreLinkRequest $request)
    {
        $this->authorize('create', DigitalLink::class);

        $link = DigitalLink::create([
            ...$request->validated(),
            'created_by' => $request->user()->id,
        ]);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'link.created',
            'auditable_type' => DigitalLink::class,
            'auditable_id' => $link->id,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        return response()->json(new DigitalLinkResource($link), 201);
    }

    public function show(Request $request, DigitalLink $link)
    {
        $this->authorize('view', $link);

        return new DigitalLinkResource($link->load(['creator', 'seller', 'sale']));
    }

    public function update(UpdateLinkRequest $request, DigitalLink $link)
    {
        $this->authorize('update', $link);

        $link->update($request->validated());

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'link.updated',
            'auditable_type' => DigitalLink::class,
            'auditable_id' => $link->id,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        return new DigitalLinkResource($link);
    }

    public function destroy(Request $request, DigitalLink $link)
    {
        $this->authorize('delete', $link);

        if ($link->sale()->exists()) {
            abort(409, 'No se puede eliminar un enlace que ya fue vendido.');
        }

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'link.deleted',
            'auditable_type' => DigitalLink::class,
            'auditable_id' => $link->id,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        $link->delete();

        return response()->noContent();
    }

    public function sell(SellLinkRequest $request, DigitalLink $link, SellLinkAction $action)
    {
        $data = $request->validated();

        $sale = $action->execute(
            $link,
            $request->user(),
            (float) $data['price'],
            $data['observation'] ?? null,
            $request->file('receipt'),
        );

        return response()->json(new SaleResource($sale->load(['digitalLink', 'seller'])), 201);
    }

    public function reserve(Request $request, DigitalLink $link, ReserveLinkAction $action)
    {
        $this->authorize('reserve', $link);

        $reserved = $action->execute($link, $request->user());

        return new DigitalLinkResource($reserved->load(['creator', 'seller', 'reservedBy']));
    }
}
