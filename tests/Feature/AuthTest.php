<?php

use App\Enums\UserRole;
use App\Models\DigitalLink;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('registers a new seller account and returns a usable token', function () {
    $response = $this->postJson('/api/register', [
        'name' => 'Nuevo Socio',
        'email' => 'nuevo-socio@ventasenlaces.local',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertCreated()->assertJsonStructure(['token', 'user' => ['id', 'email', 'role']]);
    $response->assertJsonPath('user.role', UserRole::Seller->value);

    $user = User::where('email', 'nuevo-socio@ventasenlaces.local')->firstOrFail();
    expect($user->role)->toBe(UserRole::Seller);
    expect($user->is_active)->toBeTrue();
    expect(Hash::check('password123', $user->password))->toBeTrue();

    $this->withHeader('Authorization', "Bearer {$response->json('token')}")
        ->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('id', $user->id);
});

it('rejects registering with an email that is already taken', function () {
    $existing = User::factory()->create();

    $this->postJson('/api/register', [
        'name' => 'Otro',
        'email' => $existing->email,
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertStatus(422);
});

it('rejects registering when the password confirmation does not match', function () {
    $this->postJson('/api/register', [
        'name' => 'Nuevo Socio',
        'email' => 'otro-socio@ventasenlaces.local',
        'password' => 'password123',
        'password_confirmation' => 'does-not-match',
    ])->assertStatus(422);
});

it('logs in with valid credentials', function () {
    $user = User::factory()->create(['password' => bcrypt('secret123')]);

    $response = $this->postJson('/api/login', [
        'email' => $user->email,
        'password' => 'secret123',
    ]);

    $response->assertOk()->assertJsonStructure(['token', 'user' => ['id', 'email', 'role']]);
    expect($user->fresh()->last_login_at)->not->toBeNull();
});

it('rejects login with wrong password', function () {
    $user = User::factory()->create(['password' => bcrypt('secret123')]);

    $response = $this->postJson('/api/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertStatus(422);
});

it('rejects login for a deactivated user', function () {
    $user = User::factory()->inactive()->create(['password' => bcrypt('secret123')]);

    $response = $this->postJson('/api/login', [
        'email' => $user->email,
        'password' => 'secret123',
    ]);

    $response->assertStatus(422);
});

it('returns the authenticated user on /me', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user, 'sanctum')->getJson('/api/me');

    $response->assertOk()->assertJsonPath('id', $user->id);
});

it('rejects /me without a token', function () {
    $this->getJson('/api/me')->assertStatus(401);
});

it('logs out and revokes the current token', function () {
    $user = User::factory()->create();
    $token = $user->createToken('mobile')->plainTextToken;

    $response = $this->withHeader('Authorization', "Bearer {$token}")->postJson('/api/logout');

    $response->assertOk();
    expect($user->tokens()->count())->toBe(0);
});

it('lets a user update their own name and email', function () {
    $user = User::factory()->create(['name' => 'Nombre Viejo']);

    $response = $this->actingAs($user, 'sanctum')->putJson('/api/me', [
        'name' => 'Nombre Nuevo',
        'email' => 'nuevo-correo@ventasenlaces.local',
    ]);

    $response->assertOk()->assertJsonPath('name', 'Nombre Nuevo');
    expect($user->fresh()->email)->toBe('nuevo-correo@ventasenlaces.local');
});

it('rejects updating the own profile with an email already used by another user', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($user, 'sanctum')->putJson('/api/me', [
        'name' => $user->name,
        'email' => $other->email,
    ])->assertStatus(422);
});

it('changes the own password with the correct current password', function () {
    $user = User::factory()->create(['password' => bcrypt('old-password')]);

    $response = $this->actingAs($user, 'sanctum')->putJson('/api/me/password', [
        'current_password' => 'old-password',
        'new_password' => 'new-password-123',
        'new_password_confirmation' => 'new-password-123',
    ]);

    $response->assertOk();
    expect(Hash::check('new-password-123', $user->fresh()->password))->toBeTrue();
});

it('rejects a password change with the wrong current password', function () {
    $user = User::factory()->create(['password' => bcrypt('old-password')]);

    $response = $this->actingAs($user, 'sanctum')->putJson('/api/me/password', [
        'current_password' => 'not-the-real-one',
        'new_password' => 'new-password-123',
        'new_password_confirmation' => 'new-password-123',
    ]);

    $response->assertStatus(422);
});

it('allows an admin to list, create and manage users', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'sanctum')->getJson('/api/users')->assertOk();

    $storeResponse = $this->actingAs($admin, 'sanctum')->postJson('/api/users', [
        'name' => 'Nuevo Vendedor',
        'email' => 'nuevo@ventasenlaces.local',
        'password' => 'password123',
        'role' => UserRole::Seller->value,
    ]);
    $storeResponse->assertCreated();

    $newUser = User::where('email', 'nuevo@ventasenlaces.local')->firstOrFail();

    $this->actingAs($admin, 'sanctum')
        ->patchJson("/api/users/{$newUser->id}/toggle-active")
        ->assertOk()
        ->assertJsonPath('is_active', false);

    expect($newUser->fresh()->is_active)->toBeFalse();
});

it('revokes all tokens when an admin resets a user password', function () {
    $admin = User::factory()->admin()->create();
    $seller = User::factory()->create();
    $seller->createToken('mobile');

    $response = $this->actingAs($admin, 'sanctum')->patchJson("/api/users/{$seller->id}/reset-password", [
        'new_password' => 'temporal123',
    ]);

    $response->assertOk();
    expect($seller->tokens()->count())->toBe(0);
    expect(Hash::check('temporal123', $seller->fresh()->password))->toBeTrue();
});

it('forbids a seller from managing users', function () {
    $seller = User::factory()->create();

    $this->actingAs($seller, 'sanctum')->getJson('/api/users')->assertStatus(403);
    $this->actingAs($seller, 'sanctum')->postJson('/api/users', [
        'name' => 'X', 'email' => 'x@x.com', 'password' => 'password123', 'role' => 'seller',
    ])->assertStatus(403);
});

it('lets an admin update a user name, email and role', function () {
    $admin = User::factory()->admin()->create();
    $seller = User::factory()->create();

    $response = $this->actingAs($admin, 'sanctum')->putJson("/api/users/{$seller->id}", [
        'name' => 'Vendedor Actualizado',
        'email' => $seller->email,
        'role' => UserRole::Admin->value,
    ]);

    $response->assertOk()->assertJsonPath('name', 'Vendedor Actualizado');
    expect($seller->fresh()->role)->toBe(UserRole::Admin);
});

it('blocks an admin from changing their own role through the update endpoint', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'sanctum')->putJson("/api/users/{$admin->id}", [
        'name' => $admin->name,
        'email' => $admin->email,
        'role' => UserRole::Seller->value,
    ])->assertStatus(422);

    expect($admin->fresh()->role)->toBe(UserRole::Admin);
});

it('lets an admin soft delete a seller and blocks their login afterwards', function () {
    $admin = User::factory()->admin()->create();
    $seller = User::factory()->create(['password' => bcrypt('secret123')]);
    $seller->createToken('mobile');

    $response = $this->actingAs($admin, 'sanctum')->deleteJson("/api/users/{$seller->id}");

    $response->assertNoContent();
    expect(User::find($seller->id))->toBeNull();
    expect(User::withTrashed()->find($seller->id)->deleted_at)->not->toBeNull();
    expect($seller->tokens()->count())->toBe(0);

    $this->postJson('/api/login', ['email' => $seller->email, 'password' => 'secret123'])
        ->assertStatus(422);
});

it('preserves the seller name on old sales after the seller is deleted', function () {
    $admin = User::factory()->admin()->create();
    $seller = User::factory()->create(['name' => 'Vendedor Historico']);
    $link = DigitalLink::factory()->create(['created_by' => $admin->id]);
    $sale = Sale::factory()->create(['digital_link_id' => $link->id, 'seller_id' => $seller->id]);

    $this->actingAs($admin, 'sanctum')->deleteJson("/api/users/{$seller->id}")->assertNoContent();

    $response = $this->actingAs($admin, 'sanctum')->getJson("/api/sales/{$sale->id}");

    $response->assertOk()->assertJsonPath('seller.name', 'Vendedor Historico');
});

it('blocks deleting an admin or your own account', function () {
    $admin = User::factory()->admin()->create();
    $otherAdmin = User::factory()->admin()->create();

    $this->actingAs($admin, 'sanctum')->deleteJson("/api/users/{$otherAdmin->id}")->assertStatus(422);
    $this->actingAs($admin, 'sanctum')->deleteJson("/api/users/{$admin->id}")->assertStatus(422);
});

it('forbids a seller from updating or deleting users', function () {
    $seller = User::factory()->create();
    $otherSeller = User::factory()->create();

    $this->actingAs($seller, 'sanctum')->putJson("/api/users/{$otherSeller->id}", [
        'name' => 'X', 'email' => $otherSeller->email, 'role' => 'seller',
    ])->assertStatus(403);
    $this->actingAs($seller, 'sanctum')->deleteJson("/api/users/{$otherSeller->id}")->assertStatus(403);
});
