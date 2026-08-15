<?php

namespace App\Http\Controllers\Api;

use App\Enums\GeminiOrderStatus;
use App\Enums\LinkState;
use App\Http\Controllers\Controller;
use App\Models\DigitalLink;
use App\Models\GeminiOrder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class GeminiWebhookController extends Controller
{
    /** Eventos que generan un link exitoso. */
    private const SUCCESS_EVENTS = ['order.success', 'order.partial'];

    /** Eventos que representan fallo. */
    private const FAILED_EVENTS = ['order.failed'];

    /**
     * Recibe notificaciones de GeminiOffer cuando una orden cambia de estado.
     * No requiere autenticación — usa firma HMAC-SHA256 para verificar origen.
     */
    public function __invoke(Request $request): Response
    {
        if (! $this->signatureIsValid($request)) {
            Log::warning('GeminiOffer webhook: firma inválida.', [
                'ip' => $request->ip(),
            ]);

            return response('Unauthorized', 401);
        }

        $payload = $request->json()->all();
        $eventType = $payload['type'] ?? null;
        $taskId = $payload['data']['task_id'] ?? null;

        if (! $taskId) {
            return response('OK', 200);
        }

        $order = GeminiOrder::whereJsonContains('task_ids', $taskId)->first();

        if (! $order || in_array($order->status, [GeminiOrderStatus::Completed, GeminiOrderStatus::Failed])) {
            // Orden no encontrada o ya procesada — idempotencia.
            return response('OK', 200);
        }

        if (in_array($eventType, self::SUCCESS_EVENTS)) {
            $this->processSuccess($order, $taskId, $payload['data']);
        } elseif (in_array($eventType, self::FAILED_EVENTS)) {
            $this->processFailure($order, $taskId, $payload['data']);
        }

        return response('OK', 200);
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

    private function processSuccess(GeminiOrder $order, string $taskId, array $data): void
    {
        $offerLink = $data['result']['offer_link'] ?? null;

        if ($offerLink) {
            DigitalLink::create([
                'url' => $offerLink,
                'title' => $this->extractOfferCode($offerLink),
                'state' => LinkState::Available,
                'created_by' => $order->requested_by,
            ]);

            // Incremento manual para evitar NULL + 1 = NULL en PostgreSQL.
            $order->links_created = ($order->links_created ?? 0) + 1;
            $order->save();
        }

        $this->checkAndFinalizeOrder($order);
    }

    private function processFailure(GeminiOrder $order, string $taskId, array $data): void
    {
        $this->checkAndFinalizeOrder($order, $data['error_code'] ?? 'UNKNOWN_ERROR');
    }

    /**
     * Marca la orden como completada o fallida cuando todos los task_ids terminaron.
     * "Terminado" = links_created + failed_count == quantity.
     * Como solo tenemos links_created, comparamos contra la cantidad total esperada.
     */
    private function checkAndFinalizeOrder(GeminiOrder $order, ?string $errorCode = null): void
    {
        // Recarga para tener el valor actualizado tras el increment().
        $order->refresh();

        $expectedLinks = count($order->task_ids);
        $processed = (int) ($order->links_created ?? 0);

        // Aún hay task_ids sin respuesta — seguimos esperando.
        if ($processed < $expectedLinks && ! $errorCode) {
            $order->status = GeminiOrderStatus::Processing;
            $order->save();

            return;
        }

        $order->status = $processed > 0
            ? GeminiOrderStatus::Completed
            : GeminiOrderStatus::Failed;

        if ($order->status === GeminiOrderStatus::Failed && $errorCode) {
            $order->error_message = $errorCode;
        }

        $order->save();
    }

    private function signatureIsValid(Request $request): bool
    {
        $secret = config('services.gemini_offer.webhook_secret');
        $timestamp = $request->header('X-Webhook-Timestamp');
        $signature = $request->header('X-Webhook-Signature');

        if (! $secret || ! $timestamp || ! $signature) {
            return false;
        }

        // Rechazar si el timestamp tiene más de 5 minutos.
        if (abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        $expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);

        return hash_equals($expected, $signature);
    }
}
