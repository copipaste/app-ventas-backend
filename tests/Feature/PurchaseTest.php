<?php

use App\Models\Purchase;
use App\Models\User;

it('lets an admin list and register purchases', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'sanctum')->postJson('/api/purchases', [
        'amount' => 150,
        'purchase_date' => now()->toDateString(),
        'concept' => 'Nuevo lote de enlaces',
        'responsible_user_id' => $admin->id,
    ])->assertCreated();

    $this->actingAs($admin, 'sanctum')->getJson('/api/purchases')->assertOk();
});

it('forbids a seller from listing or registering purchases', function () {
    $seller = User::factory()->create();

    $this->actingAs($seller, 'sanctum')->getJson('/api/purchases')->assertStatus(403);
    $this->actingAs($seller, 'sanctum')->postJson('/api/purchases', [
        'amount' => 100,
        'purchase_date' => now()->toDateString(),
        'concept' => 'Intento no autorizado',
        'responsible_user_id' => $seller->id,
    ])->assertStatus(403);
});

it('searches purchases by concept', function () {
    $admin = User::factory()->admin()->create();
    Purchase::factory()->create(['concept' => 'Servidor VPS']);
    Purchase::factory()->create(['concept' => 'Licencia software']);

    $response = $this->actingAs($admin, 'sanctum')->getJson('/api/purchases?search=VPS');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
});

it('paginates purchases at 20 per page', function () {
    $admin = User::factory()->admin()->create();
    Purchase::factory()->count(25)->create();

    $response = $this->actingAs($admin, 'sanctum')->getJson('/api/purchases');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(20);
    expect($response->json('meta.last_page'))->toBe(2);
});

it('rejects a purchase amount of zero or less', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'sanctum')->postJson('/api/purchases', [
        'amount' => 0,
        'purchase_date' => now()->toDateString(),
        'concept' => 'Inválida',
        'responsible_user_id' => $admin->id,
    ])->assertStatus(422);
});

it('forbids a seller from downloading a purchase receipt', function () {
    $seller = User::factory()->create();
    $purchase = Purchase::factory()->create();

    $this->actingAs($seller, 'sanctum')->get("/api/purchases/{$purchase->id}/receipt")->assertStatus(403);
});

it('lets an admin update a purchase', function () {
    $admin = User::factory()->admin()->create();
    $purchase = Purchase::factory()->create(['concept' => 'Original']);

    $this->actingAs($admin, 'sanctum')->putJson("/api/purchases/{$purchase->id}", [
        'amount' => 200,
        'purchase_date' => now()->toDateString(),
        'concept' => 'Actualizado',
        'responsible_user_id' => $admin->id,
    ])->assertOk()->assertJsonPath('concept', 'Actualizado');
});

it('forbids a seller from updating a purchase', function () {
    $seller = User::factory()->create();
    $purchase = Purchase::factory()->create();

    $this->actingAs($seller, 'sanctum')->putJson("/api/purchases/{$purchase->id}", [
        'amount' => 200,
        'purchase_date' => now()->toDateString(),
        'concept' => 'Intento no autorizado',
        'responsible_user_id' => $seller->id,
    ])->assertStatus(403);
});

it('lets an admin delete a purchase', function () {
    $admin = User::factory()->admin()->create();
    $purchase = Purchase::factory()->create();

    $this->actingAs($admin, 'sanctum')->deleteJson("/api/purchases/{$purchase->id}")->assertNoContent();
    expect(Purchase::find($purchase->id))->toBeNull();
});

it('forbids a seller from deleting a purchase', function () {
    $seller = User::factory()->create();
    $purchase = Purchase::factory()->create();

    $this->actingAs($seller, 'sanctum')->deleteJson("/api/purchases/{$purchase->id}")->assertStatus(403);
});
