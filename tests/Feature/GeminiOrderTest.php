<?php

use App\Enums\GeminiOrderStatus;
use App\Models\DigitalLink;
use App\Models\GeminiOrder;
use App\Models\User;
use Illuminate\Support\Facades\Http;

it('creates a gemini order storing the task_ids array', function () {
    $admin = User::factory()->admin()->create();

    Http::fake([
        '*/orders' => Http::response([
            'success' => true,
            'data' => [
                'accepted' => 2,
                'orders' => [
                    ['task_id' => 'sbx_001', 'status' => 'queued'],
                    ['task_id' => 'sbx_002', 'status' => 'queued'],
                ],
            ],
        ], 201),
    ]);

    $response = $this->actingAs($admin, 'sanctum')
        ->postJson('/api/gemini/orders', ['quantity' => 2]);

    $response->assertCreated()
        ->assertJsonPath('quantity', 2)
        ->assertJsonPath('status', GeminiOrderStatus::Pending->value);

    $this->assertDatabaseHas('gemini_orders', [
        'quantity' => 2,
        'status' => 'pending',
        'requested_by' => $admin->id,
    ]);

    $order = GeminiOrder::first();
    expect($order->task_ids)->toBe(['sbx_001', 'sbx_002']);
});

it('returns processing status while any task is not ready', function () {
    $admin = User::factory()->admin()->create();
    $order = GeminiOrder::create([
        'task_ids' => ['sbx_001', 'sbx_002'],
        'quantity' => 2,
        'status' => GeminiOrderStatus::Pending,
        'requested_by' => $admin->id,
    ]);

    Http::fake([
        '*/orders/sbx_001' => Http::response(['success' => true, 'data' => ['status' => 'success', 'result' => ['offer_link' => 'https://one.google.com/NEX1']]]),
        '*/orders/sbx_002' => Http::response(['success' => true, 'data' => ['status' => 'processing', 'result' => null]]),
    ]);

    $this->actingAs($admin, 'sanctum')
        ->getJson("/api/gemini/orders/{$order->id}")
        ->assertOk()
        ->assertJsonPath('status', GeminiOrderStatus::Processing->value);

    expect(DigitalLink::count())->toBe(0);
});

it('creates digital links when all tasks complete with success', function () {
    $admin = User::factory()->admin()->create();
    $order = GeminiOrder::create([
        'task_ids' => ['sbx_001', 'sbx_002'],
        'quantity' => 2,
        'status' => GeminiOrderStatus::Pending,
        'requested_by' => $admin->id,
    ]);

    Http::fake([
        '*/orders/sbx_001' => Http::response(['success' => true, 'data' => ['status' => 'success', 'result' => ['offer_link' => 'https://one.google.com/NEX1'], 'error_code' => null]]),
        '*/orders/sbx_002' => Http::response(['success' => true, 'data' => ['status' => 'success', 'result' => ['offer_link' => 'https://one.google.com/NEX2'], 'error_code' => null]]),
    ]);

    $response = $this->actingAs($admin, 'sanctum')
        ->getJson("/api/gemini/orders/{$order->id}");

    $response->assertOk()
        ->assertJsonPath('status', GeminiOrderStatus::Completed->value)
        ->assertJsonPath('links_created', 2);

    expect(DigitalLink::where('title', 'Google One 18M')->count())->toBe(2);
    expect($order->fresh()->status)->toBe(GeminiOrderStatus::Completed);
});

it('does not re-create links if already completed', function () {
    $admin = User::factory()->admin()->create();
    $order = GeminiOrder::create([
        'task_ids' => ['sbx_001'],
        'quantity' => 1,
        'status' => GeminiOrderStatus::Completed,
        'links_created' => 1,
        'requested_by' => $admin->id,
    ]);

    Http::fake();

    $this->actingAs($admin, 'sanctum')
        ->getJson("/api/gemini/orders/{$order->id}")
        ->assertOk()
        ->assertJsonPath('status', GeminiOrderStatus::Completed->value)
        ->assertJsonPath('links_created', 1);

    Http::assertNothingSent();
    expect(DigitalLink::count())->toBe(0);
});

it('marks as failed when all tasks fail', function () {
    $admin = User::factory()->admin()->create();
    $order = GeminiOrder::create([
        'task_ids' => ['sbx_fail'],
        'quantity' => 1,
        'status' => GeminiOrderStatus::Pending,
        'requested_by' => $admin->id,
    ]);

    Http::fake([
        '*/orders/sbx_fail' => Http::response(['success' => true, 'data' => ['status' => 'failed', 'result' => null, 'error_code' => 'INSUFFICIENT_BALANCE']]),
    ]);

    $this->actingAs($admin, 'sanctum')
        ->getJson("/api/gemini/orders/{$order->id}")
        ->assertOk()
        ->assertJsonPath('status', GeminiOrderStatus::Failed->value)
        ->assertJsonPath('error', 'INSUFFICIENT_BALANCE');

    expect(DigitalLink::count())->toBe(0);
});

it('rejects quantity outside 1-100', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/gemini/orders', ['quantity' => 0])
        ->assertStatus(422);

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/gemini/orders', ['quantity' => 101])
        ->assertStatus(422);
});

it('forbids sellers from creating gemini orders', function () {
    $seller = User::factory()->create();

    Http::fake();

    $this->actingAs($seller, 'sanctum')
        ->postJson('/api/gemini/orders', ['quantity' => 5])
        ->assertStatus(403);

    Http::assertNothingSent();
});
