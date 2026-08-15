<?php

use App\Enums\GeminiOrderStatus;
use App\Models\DigitalLink;
use App\Models\GeminiOrder;
use App\Models\User;

/** Genera headers HMAC válidos para el webhook. */
function webhookHeaders(string $body, string $secret = 'test_secret'): array
{
    $timestamp = (string) time();
    $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);

    return [
        'X-Webhook-Timestamp' => $timestamp,
        'X-Webhook-Signature' => $signature,
        'Content-Type' => 'application/json',
    ];
}

/** Payload de éxito para un task_id. */
function successPayload(string $taskId, string $offerLink): string
{
    return json_encode([
        'type' => 'order.success',
        'data' => [
            'task_id' => $taskId,
            'status' => 'success',
            'result' => ['offer_link' => $offerLink],
            'error_code' => null,
        ],
    ]);
}

/** Payload de fallo para un task_id. */
function failedPayload(string $taskId, string $errorCode = 'QUOTA_LIMIT'): string
{
    return json_encode([
        'type' => 'order.failed',
        'data' => [
            'task_id' => $taskId,
            'status' => 'failed',
            'result' => null,
            'error_code' => $errorCode,
        ],
    ]);
}

beforeEach(function () {
    config(['services.gemini_offer.webhook_secret' => 'test_secret']);
});

it('returns 401 with an invalid signature', function () {
    $this->postJson('/api/gemini-webhook', [], [
        'X-Webhook-Timestamp' => (string) time(),
        'X-Webhook-Signature' => 'sha256=invalidsignature',
    ])->assertStatus(401);
});

it('creates a digital link and marks order completed on order.success', function () {
    $admin = User::factory()->admin()->create();
    $order = GeminiOrder::create([
        'task_ids' => ['task_001'],
        'quantity' => 1,
        'status' => GeminiOrderStatus::Pending,
        'requested_by' => $admin->id,
    ]);

    $body = successPayload('task_001', 'https://one.google.com/NEX001');

    $this->call('POST', '/api/gemini-webhook', [], [], [], $this->transformHeadersToServerVars(webhookHeaders($body)), $body)
        ->assertOk();

    expect(DigitalLink::where('url', 'https://one.google.com/NEX001')->exists())->toBeTrue();
    expect($order->fresh()->status)->toBe(GeminiOrderStatus::Completed);
    expect($order->fresh()->links_created)->toBe(1);
});

it('marks order as completed only when all task_ids succeed', function () {
    $admin = User::factory()->admin()->create();
    $order = GeminiOrder::create([
        'task_ids' => ['task_001', 'task_002'],
        'quantity' => 2,
        'status' => GeminiOrderStatus::Pending,
        'requested_by' => $admin->id,
    ]);

    // Primer webhook — aún hay uno pendiente.
    $body1 = successPayload('task_001', 'https://one.google.com/NEX001');
    $this->call('POST', '/api/gemini-webhook', [], [], [], $this->transformHeadersToServerVars(webhookHeaders($body1)), $body1)
        ->assertOk();

    expect($order->fresh()->status)->toBe(GeminiOrderStatus::Processing);
    expect(DigitalLink::count())->toBe(1);

    // Segundo webhook — ahora sí están todos.
    $body2 = successPayload('task_002', 'https://one.google.com/NEX002');
    $this->call('POST', '/api/gemini-webhook', [], [], [], $this->transformHeadersToServerVars(webhookHeaders($body2)), $body2)
        ->assertOk();

    expect($order->fresh()->status)->toBe(GeminiOrderStatus::Completed);
    expect(DigitalLink::count())->toBe(2);
});

it('marks order as failed on order.failed event', function () {
    $admin = User::factory()->admin()->create();
    $order = GeminiOrder::create([
        'task_ids' => ['task_fail'],
        'quantity' => 1,
        'status' => GeminiOrderStatus::Pending,
        'requested_by' => $admin->id,
    ]);

    $body = failedPayload('task_fail', 'INSUFFICIENT_BALANCE');
    $this->call('POST', '/api/gemini-webhook', [], [], [], $this->transformHeadersToServerVars(webhookHeaders($body)), $body)
        ->assertOk();

    expect($order->fresh()->status)->toBe(GeminiOrderStatus::Failed);
    expect($order->fresh()->error_message)->toBe('INSUFFICIENT_BALANCE');
    expect(DigitalLink::count())->toBe(0);
});

it('is idempotent — ignores duplicated webhook for completed order', function () {
    $admin = User::factory()->admin()->create();
    $order = GeminiOrder::create([
        'task_ids' => ['task_done'],
        'quantity' => 1,
        'status' => GeminiOrderStatus::Completed,
        'links_created' => 1,
        'requested_by' => $admin->id,
    ]);

    $body = successPayload('task_done', 'https://one.google.com/NEX001');
    $this->call('POST', '/api/gemini-webhook', [], [], [], $this->transformHeadersToServerVars(webhookHeaders($body)), $body)
        ->assertOk();

    // No debe crear un segundo link.
    expect(DigitalLink::count())->toBe(0);
});

it('returns 200 for unknown task_id without crashing', function () {
    $body = successPayload('task_unknown', 'https://one.google.com/NEX999');
    $this->call('POST', '/api/gemini-webhook', [], [], [], $this->transformHeadersToServerVars(webhookHeaders($body)), $body)
        ->assertOk();
});
