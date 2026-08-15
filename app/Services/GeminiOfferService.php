<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeminiOfferService
{
    private string $baseUrl;

    private string $apiKey;

    public function __construct()
    {
        $this->baseUrl = config('services.gemini_offer.base_url');
        $this->apiKey = config('services.gemini_offer.key');
    }

    /**
     * Crea una orden extract_18m y retorna el array de task_ids.
     * Para quantity=N, GeminiOffer devuelve N task_ids en data.orders[].
     *
     * @return string[]
     *
     * @throws RuntimeException
     */
    public function createOrder(int $quantity): array
    {
        $response = Http::withToken($this->apiKey)
            ->post("{$this->baseUrl}/orders", [
                'service' => 'extract_18m',
                'quantity' => $quantity,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException(
                $response->json('error.message') ?? 'Error al crear la orden en GeminiOffer.',
            );
        }

        $orders = $response->json('data.orders') ?? [];

        if (empty($orders)) {
            throw new RuntimeException('GeminiOffer no devolvió ninguna orden.');
        }

        return collect($orders)->pluck('task_id')->filter()->values()->all();
    }

    /**
     * Retorna estadísticas de órdenes por período + tasa de éxito del servicio.
     *
     * @throws RuntimeException
     */
    public function getStats(): array
    {
        [$orders, $services] = [
            Http::withToken($this->apiKey)->get("{$this->baseUrl}/stats/orders"),
            Http::withToken($this->apiKey)->get("{$this->baseUrl}/stats/services?range=all_time"),
        ];

        return [
            'periods' => $orders->json('data'),
            'service' => collect($services->json('data.services'))->firstWhere('code', 'extract_18m'),
        ];
    }

    /**
     * Retorna el historial de órdenes paginado.
     *
     * @throws RuntimeException
     */
    public function getHistory(int $page = 1, int $limit = 20): array
    {
        $response = Http::withToken($this->apiKey)
            ->get("{$this->baseUrl}/orders", [
                'service' => 'extract_18m',
                'page' => $page,
                'limit' => $limit,
                'sort' => '-created_at',
            ]);

        return [
            'data' => $response->json('data') ?? [],
            'meta' => $response->json('meta') ?? [],
        ];
    }

    /**
     * Retorna el saldo de créditos disponibles.
     *
     * @throws RuntimeException
     */
    public function getBalance(): array
    {
        $response = Http::withToken($this->apiKey)
            ->get("{$this->baseUrl}/balance");

        if (! $response->successful()) {
            throw new RuntimeException('Error al consultar el saldo de GeminiOffer.');
        }

        return $response->json('data');
    }

    /**
     * Consulta el estado de una orden individual por task_id.
     * Retorna el objeto data tal como lo devuelve la API:
     *   - status: queued | processing | success | failed | partial | cancelled
     *   - result.offer_link: URL de activación (solo cuando status = success)
     *   - error_code: código de fallo (cuando status = failed)
     *
     * @throws RuntimeException
     */
    public function getOrder(string $taskId): array
    {
        $response = Http::withToken($this->apiKey)
            ->get("{$this->baseUrl}/orders/{$taskId}");

        if ($response->status() === 404) {
            throw new RuntimeException("La orden {$taskId} no existe en GeminiOffer.");
        }

        if (! $response->successful()) {
            throw new RuntimeException(
                $response->json('error.message') ?? 'Error al consultar la orden.',
            );
        }

        return $response->json('data');
    }
}
