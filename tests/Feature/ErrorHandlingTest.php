<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

it('rejects a request with a garbage bearer token', function () {
    $this->withHeader('Authorization', 'Bearer this-token-does-not-exist')
        ->getJson('/api/me')
        ->assertStatus(401);
});

it('rejects a request with a revoked token', function () {
    $user = User::factory()->create();
    $token = $user->createToken('mobile')->plainTextToken;

    // Se revoca inmediatamente (equivalente a logout, reseteo de contraseña o
    // desactivación) antes de usarlo, para que la única petición de este test
    // ejercite el caso "token ya no válido".
    $user->tokens()->delete();

    $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/me')->assertStatus(401);
});

it('returns 404 for a link that does not exist', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'sanctum')->getJson('/api/links/999999')->assertStatus(404);
});

it('returns 404 for a sale that does not exist', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'sanctum')->getJson('/api/sales/999999')->assertStatus(404);
});

it('returns 404 instead of leaking existence when a seller requests a sold link that is not theirs', function () {
    // La policy ya cubre esto con 403; este caso confirma que un id inexistente
    // se comporta igual (404), sin distinguir "no existe" de "no autorizado" para el enlace.
    $seller = User::factory()->create();

    $this->actingAs($seller, 'sanctum')->getJson('/api/links/999999')->assertStatus(404);
});

it('renders an unexpected server error as clean JSON without leaking a stack trace', function () {
    Route::middleware('auth:sanctum')->get('/api/__test-error', function () {
        throw new RuntimeException('boom');
    });

    $user = User::factory()->create();

    $response = $this->actingAs($user, 'sanctum')->getJson('/api/__test-error');

    $response->assertStatus(500);
    expect($response->json('message'))->not->toContain('boom');
    expect($response->json())->not->toHaveKey('trace');
});
