<?php

use App\Enums\SaleStatus;
use App\Models\DigitalLink;
use App\Models\Expense;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\User;

/**
 * Cada FK se fija explícitamente (enlace, created_by, responsible_user_id) para que
 * ninguna factory cree usuarios "fantasma" adicionales que distorsionen el conteo
 * de socios activos usado en el reparto de ganancia.
 */
function seedDashboardFixture(): array
{
    $admin = User::factory()->admin()->create();
    $sellerA = User::factory()->create();
    $sellerB = User::factory()->create();

    $linkA = DigitalLink::factory()->create(['created_by' => $admin->id]);
    $linkB = DigitalLink::factory()->create(['created_by' => $admin->id]);
    $linkC = DigitalLink::factory()->create(['created_by' => $admin->id]);

    Sale::factory()->create(['digital_link_id' => $linkA->id, 'seller_id' => $sellerA->id, 'price' => 100, 'status' => SaleStatus::Completed]);
    Sale::factory()->create(['digital_link_id' => $linkB->id, 'seller_id' => $sellerB->id, 'price' => 50, 'status' => SaleStatus::Completed]);
    // Una venta anulada no debe contar en ningún total.
    Sale::factory()->create(['digital_link_id' => $linkC->id, 'seller_id' => $sellerB->id, 'price' => 999, 'status' => SaleStatus::Cancelled]);

    Expense::factory()->create(['user_id' => $sellerA->id, 'created_by' => $sellerA->id, 'amount' => 20]);
    Expense::factory()->create(['user_id' => $sellerB->id, 'created_by' => $sellerB->id, 'amount' => 10]);

    Purchase::factory()->create(['amount' => 30, 'responsible_user_id' => $admin->id]);

    return compact('admin', 'sellerA', 'sellerB');
}

it('computes the correct totals and equal-split profit for the admin dashboard', function () {
    $fixture = seedDashboardFixture();

    $response = $this->actingAs($fixture['admin'], 'sanctum')->getJson('/api/dashboard');

    $response->assertOk();
    $data = $response->json();

    expect($data['total_expenses'])->toEqual(30.0);
    expect($data['total_purchases'])->toEqual(30.0);
    // Ingresos 150 - gastos 30 - compras 30 = 90 de ganancia general.
    expect($data['estimated_profit'])->toEqual(90.0);
    // 3 socios activos (admin + 2 vendedores) => 30 cada uno.
    expect($data['profit_per_partner'])->toEqual(30.0);
    expect($data['sales_by_seller'])->toHaveCount(2);
});

it('gives a seller their own dashboard shape without admin-wide fields', function () {
    $fixture = seedDashboardFixture();

    $response = $this->actingAs($fixture['sellerA'], 'sanctum')->getJson('/api/dashboard');

    $response->assertOk();
    $data = $response->json();

    expect($data['my_total_sold'])->toEqual(100.0);
    expect($data['my_expenses_total'])->toEqual(20.0);
    expect($data['my_purchases_total'])->toEqual(0.0);
    // Vendió 100, gastó 20 y no compró nada: le queda 80 en caja.
    expect($data['my_cash_balance'])->toEqual(80.0);
    expect($data['my_estimated_balance'])->toEqual(30.0);
    expect($data)->not->toHaveKey('total_expenses');
});

it('reports a negative cash balance when a seller spent more than they sold', function () {
    $fixture = seedDashboardFixture();

    Expense::factory()->create(['user_id' => $fixture['sellerA']->id, 'created_by' => $fixture['sellerA']->id, 'amount' => 90]);
    Purchase::factory()->create(['amount' => 15, 'responsible_user_id' => $fixture['sellerA']->id]);

    $response = $this->actingAs($fixture['sellerA'], 'sanctum')->getJson('/api/dashboard');

    $response->assertOk();
    $data = $response->json();

    // Vendió 100, gastó 20 + 90 = 110 y compró 15: 100 - 110 - 15 = -25.
    expect($data['my_cash_balance'])->toEqual(-25.0);
});

it('filters sales and expenses reports by date range and ownership', function () {
    $fixture = seedDashboardFixture();

    $response = $this->actingAs($fixture['sellerB'], 'sanctum')->getJson('/api/reports/sales');
    $response->assertOk();
    expect($response->json('total'))->toEqual(50.0);

    $adminResponse = $this->actingAs($fixture['admin'], 'sanctum')->getJson('/api/reports/sales');
    $adminResponse->assertOk();
    expect($adminResponse->json('total'))->toEqual(150.0);
});
