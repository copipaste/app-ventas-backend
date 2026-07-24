<?php

use App\Enums\SaleStatus;
use App\Models\CashClosing;
use App\Models\DigitalLink;
use App\Models\Expense;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\User;

it('lets an admin create a cash closing that snapshots totals since the last one', function () {
    $admin = User::factory()->admin()->create();
    $seller = User::factory()->create();
    $link = DigitalLink::factory()->create(['created_by' => $admin->id]);

    Sale::factory()->create([
        'digital_link_id' => $link->id,
        'seller_id' => $seller->id,
        'price' => 100,
        'status' => SaleStatus::Completed,
        'sale_date' => now(),
    ]);
    Expense::factory()->create(['user_id' => $seller->id, 'created_by' => $seller->id, 'amount' => 20, 'expense_date' => now()]);
    Purchase::factory()->create(['amount' => 10, 'responsible_user_id' => $admin->id, 'purchase_date' => now()]);

    $response = $this->actingAs($admin, 'sanctum')->postJson('/api/cash-closings', ['notes' => 'Cierre semanal']);

    $response->assertCreated();
    expect($response->json('total_sales'))->toEqual(100.0);
    expect($response->json('total_expenses'))->toEqual(20.0);
    expect($response->json('total_purchases'))->toEqual(10.0);
    expect($response->json('net_profit'))->toEqual(70.0);
    // 2 socios activos (admin + vendedor) => 35 cada uno.
    expect($response->json('profit_per_partner'))->toEqual(35.0);
    expect($response->json('notes'))->toBe('Cierre semanal');
});

it('excludes sales already covered by a previous closing from the next one', function () {
    $admin = User::factory()->admin()->create();
    $link = DigitalLink::factory()->create(['created_by' => $admin->id]);

    Sale::factory()->create([
        'digital_link_id' => $link->id,
        'seller_id' => $admin->id,
        'price' => 100,
        'status' => SaleStatus::Completed,
        'sale_date' => now(),
    ]);

    $this->actingAs($admin, 'sanctum')->postJson('/api/cash-closings')->assertCreated();

    $linkB = DigitalLink::factory()->create(['created_by' => $admin->id]);
    Sale::factory()->create([
        'digital_link_id' => $linkB->id,
        'seller_id' => $admin->id,
        'price' => 40,
        'status' => SaleStatus::Completed,
        'sale_date' => now(),
    ]);

    $second = $this->actingAs($admin, 'sanctum')->postJson('/api/cash-closings');

    $second->assertCreated();
    expect($second->json('total_sales'))->toEqual(40.0);
    expect(CashClosing::count())->toBe(2);
});

it('lists cash closings ordered from newest to oldest', function () {
    $admin = User::factory()->admin()->create();
    $older = CashClosing::factory()->create(['period_end' => now()->subWeek(), 'closed_by' => $admin->id, 'notes' => 'Más antiguo']);
    $newer = CashClosing::factory()->create(['period_end' => now(), 'closed_by' => $admin->id, 'notes' => 'Más reciente']);

    $response = $this->actingAs($admin, 'sanctum')->getJson('/api/cash-closings');

    $response->assertOk();
    expect($response->json())->toHaveCount(2);
    expect($response->json('0.id'))->toBe($newer->id);
    expect($response->json('1.id'))->toBe($older->id);
});

it('forbids a seller from creating or listing cash closings', function () {
    $seller = User::factory()->create();

    $this->actingAs($seller, 'sanctum')->postJson('/api/cash-closings')->assertStatus(403);
    $this->actingAs($seller, 'sanctum')->getJson('/api/cash-closings')->assertStatus(403);
});

it('exposes the current period start to any authenticated user', function () {
    $seller = User::factory()->create();

    $response = $this->actingAs($seller, 'sanctum')->getJson('/api/cash-closings/current-period');

    $response->assertOk()->assertJsonStructure(['period_start']);
});
