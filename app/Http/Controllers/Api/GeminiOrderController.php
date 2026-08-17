<?php

namespace App\Http\Controllers\Api;

use App\Enums\GeminiOrderStatus;
use App\Enums\LinkState;
use App\Http\Controllers\Controller;
use App\Http\Requests\GeminiOrder\StoreGeminiOrderRequest;
use App\Models\DigitalLink;
use App\Models\GeminiOrder;
use App\Services\GeminiOfferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GeminiOrderController extends Controller
{
    /** Estados terminales en la API de GeminiOffer. */
    private const TERMINAL_STATUSES = ['success', 'failed', 'partial', 'cancelled'];

    public function __construct(private readonly GeminiOfferService $gemini) {}

    /**
     * Retorna el saldo de créditos disponibles en GeminiOffer.
     */
    public function balance(): JsonResponse
    {
        $data = $this->gemini->getBalance();

        return response()->json([
            'credit' => $data['credit'],
        ]);
    }

    /**
     * Retorna estadísticas de órdenes por período + tasa de éxito del servicio extract_18m.
     */
    public function stats(): JsonResponse
    {
        return response()->json($this->gemini->getStats());
    }

    /**
     * Retorna el historial de órdenes de GeminiOffer (paginado).
     */
    public function history(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->query('page', 1));

        return response()->json($this->gemini->getHistory($page));
    }

    /**
     * Extrae el código de activación del offer_link de GeminiOffer.
     * Ej: "https://one.google.com/u/0/offers/ABCD1234" → "ABCD1234"
     * Fallback: "Google One 18M" si no se puede parsear.
     */
    private function extractOfferCode(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH) ?? '';
        $segments = array_values(array_filter(explode('/', $path)));
        $code = end($segments);

        return ($code && strlen((string) $code) > 4) ? (string) $code : 'Google One 18M';
    }

    /**
     * Sincroniza todas las órdenes pendientes o en proceso consultando la API de GeminiOffer.
     * Útil en entornos locales donde el webhook no puede recibir llamadas externas.
     * Devuelve { synced: N, links_created: N }.
     */
    public function sync(Request $request): JsonResponse
    {
        $orders = GeminiOrder::whereIn('status', [
            GeminiOrderStatus::Pending->value,
            GeminiOrderStatus::Processing->value,
        ])->get();

        $totalSynced = 0;
        $totalLinks = 0;

        foreach ($orders as $order) {
            $results = [];

            foreach ($order->task_ids as $taskId) {
                try {
                    $results[] = $this->gemini->getOrder($taskId);
                } catch (\RuntimeException $e) {
                    // Task no encontrado en la API (ej: task_id de sandbox consultado con clave live).
                    // Lo tratamos como fallido para que la orden se cierre correctamente.
                    $results[] = ['status' => 'failed', 'error_code' => 'TASK_NOT_FOUND'];
                }
            }

            $allTerminal = collect($results)->every(
                fn ($r) => in_array($r['status'] ?? '', self::TERMINAL_STATUSES),
            );

            if (! $allTerminal) {
                $order->status = GeminiOrderStatus::Processing;
                $order->save();

                continue;
            }

            $linksCreated = 0;

            foreach ($results as $result) {
                $offerLink = $result['result']['offer_link'] ?? null;

                if ($result['status'] === 'success' && $offerLink) {
                    $exists = DigitalLink::where('url', $offerLink)->exists();

                    if (! $exists) {
                        DigitalLink::create([
                            'url' => $offerLink,
                            'title' => $this->extractOfferCode($offerLink),
                            'state' => LinkState::Available,
                            'created_by' => $order->requested_by,
                        ]);
                        $linksCreated++;
                    }
                }
            }

            $order->status = $linksCreated > 0
                ? GeminiOrderStatus::Completed
                : GeminiOrderStatus::Failed;
            $order->links_created = ($order->links_created ?? 0) + $linksCreated;

            if ($linksCreated === 0) {
                $firstError = collect($results)->firstWhere('status', '!=', 'success');
                $order->error_message = $firstError['error_code'] ?? 'NO_LINKS_GENERATED';
            }

            $order->save();

            $totalSynced++;
            $totalLinks += $linksCreated;
        }

        return response()->json([
            'synced' => $totalSynced,
            'links_created' => $totalLinks,
        ]);
    }

    /**
     * Crea una orden en GeminiOffer y persiste los task_ids.
     * Responde en <2s; GeminiOffer procesa en segundo plano.
     */
    public function store(StoreGeminiOrderRequest $request): JsonResponse
    {
        $quantity = $request->validated('quantity');

        $taskIds = $this->gemini->createOrder($quantity);

        $order = GeminiOrder::create([
            'task_ids' => $taskIds,
            'quantity' => $quantity,
            'status' => GeminiOrderStatus::Pending,
            'requested_by' => $request->user()->id,
        ]);

        return response()->json([
            'id' => $order->id,
            'status' => $order->status,
            'quantity' => $order->quantity,
        ], 201);
    }

    /**
     * Consulta el estado en GeminiOffer para todos los task_ids de la orden.
     * Cuando todos finalizan, crea los DigitalLink y marca la orden como completada.
     * El frontend llama a este endpoint cada 6 segundos (polling).
     */
    public function show(Request $request, GeminiOrder $geminiOrder): JsonResponse
    {
        // Estado terminal ya conocido: no volvemos a llamar a la API externa.
        if (in_array($geminiOrder->status, [GeminiOrderStatus::Completed, GeminiOrderStatus::Failed])) {
            return response()->json([
                'status' => $geminiOrder->status,
                'links_created' => $geminiOrder->links_created,
                'error' => $geminiOrder->error_message,
            ]);
        }

        // Consultar cada task_id individualmente.
        $results = [];
        foreach ($geminiOrder->task_ids as $taskId) {
            try {
                $results[] = $this->gemini->getOrder($taskId);
            } catch (\RuntimeException $e) {
                // Task no encontrado en la API (ej: task_id de sandbox con clave live).
                $results[] = ['status' => 'failed', 'error_code' => 'TASK_NOT_FOUND'];
            }
        }

        $allTerminal = collect($results)->every(
            fn ($r) => in_array($r['status'] ?? '', self::TERMINAL_STATUSES),
        );

        if (! $allTerminal) {
            $geminiOrder->status = GeminiOrderStatus::Processing;
            $geminiOrder->save();

            return response()->json(['status' => $geminiOrder->status]);
        }

        // Todos terminaron — crear DigitalLink para los exitosos.
        $linksCreated = 0;

        foreach ($results as $result) {
            $offerLink = $result['result']['offer_link'] ?? null;

            if ($result['status'] === 'success' && $offerLink) {
                DigitalLink::create([
                    'url' => $offerLink,
                    'title' => $this->extractOfferCode($offerLink),
                    'state' => LinkState::Available,
                    'created_by' => $geminiOrder->requested_by,
                ]);

                $linksCreated++;
            }
        }

        $geminiOrder->status = $linksCreated > 0
            ? GeminiOrderStatus::Completed
            : GeminiOrderStatus::Failed;

        $geminiOrder->links_created = $linksCreated;

        if ($linksCreated === 0) {
            $firstError = collect($results)->firstWhere('status', '!=', 'success');
            $geminiOrder->error_message = $firstError['error_code'] ?? 'NO_LINKS_GENERATED';
        }

        $geminiOrder->save();

        return response()->json([
            'status' => $geminiOrder->status,
            'links_created' => $geminiOrder->links_created,
            'error' => $geminiOrder->error_message,
        ]);
    }
}
