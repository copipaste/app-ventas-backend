<?php

namespace App\Http\Controllers\Api;

use App\Actions\CreateCashClosingAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\CashClosing\StoreCashClosingRequest;
use App\Http\Resources\CashClosingResource;
use App\Models\AuditLog;
use App\Models\CashClosing;
use Illuminate\Http\Request;

class CashClosingController extends Controller
{
    public function index()
    {
        $this->authorize('viewAny', CashClosing::class);

        return CashClosingResource::collection(
            CashClosing::with('closer')->orderByDesc('period_end')->get()
        );
    }

    public function store(StoreCashClosingRequest $request, CreateCashClosingAction $action)
    {
        $this->authorize('create', CashClosing::class);

        $closing = $action->execute($request->user(), $request->validated()['notes'] ?? null);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'cash_closing.created',
            'auditable_type' => CashClosing::class,
            'auditable_id' => $closing->id,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        return response()->json(new CashClosingResource($closing->load('closer')), 201);
    }

    /** Fecha desde la que se cuenta el período actual — visible para cualquier usuario autenticado. */
    public function currentPeriod(Request $request)
    {
        return response()->json([
            'period_start' => CreateCashClosingAction::periodStart()->toDateString(),
        ]);
    }

    /**
     * Preview del cierre que se haría ahora: totales globales + desglose por vendedor.
     * Solo admin. No persiste nada.
     */
    public function preview(Request $request, CreateCashClosingAction $action)
    {
        $this->authorize('create', CashClosing::class);

        return response()->json($action->preview());
    }
}
