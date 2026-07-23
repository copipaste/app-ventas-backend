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
