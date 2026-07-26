<?php

use App\Enums\LinkState;
use App\Models\DigitalLink;
use App\Models\Sale;
use App\Models\User;

it('lets a seller see only available links', function () {
    $seller = User::factory()->create();
    DigitalLink::factory()->count(2)->create();
    DigitalLink::factory()->sold()->create();

    $response = $this->actingAs($seller, 'sanctum')->getJson('/api/links');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(2);
});

it('lets an admin see all links regardless of state', function () {
    $admin = User::factory()->admin()->create();
    DigitalLink::factory()->count(2)->create();
    DigitalLink::factory()->sold()->create();

    $response = $this->actingAs($admin, 'sanctum')->getJson('/api/links');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(3);
});

it('auto-generates a sequential code for a new link', function () {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin, 'sanctum')->postJson('/api/links', [
        'url' => 'https://example.com/content-1',
        'title' => 'Contenido 1',
    ]);

    $response->assertCreated();
    expect($response->json('code'))->toMatch('/^CTA-\d{5}$/');
});

it('searches links by title', function () {
    $admin = User::factory()->admin()->create();
    DigitalLink::factory()->create(['title' => 'Curso de marketing']);
    DigitalLink::factory()->create(['title' => 'Suscripción de streaming']);

    $response = $this->actingAs($admin, 'sanctum')->getJson('/api/links?search=marketing');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
});

it('paginates links at 20 per page', function () {
    $admin = User::factory()->admin()->create();
    DigitalLink::factory()->count(25)->create();

    $response = $this->actingAs($admin, 'sanctum')->getJson('/api/links');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(20);
    expect($response->json('meta.last_page'))->toBe(2);
});

it('forbids a seller from creating a link', function () {
    $seller = User::factory()->create();

    $this->actingAs($seller, 'sanctum')->postJson('/api/links', [
        'url' => 'https://example.com/content-1',
    ])->assertStatus(403);
});

it('rejects an invalid url when creating a link', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'sanctum')->postJson('/api/links', [
        'url' => 'not-a-url',
    ])->assertStatus(422);
});

it('forbids a seller from viewing a sold link that is not theirs', function () {
    $seller = User::factory()->create();
    $sold = DigitalLink::factory()->sold()->create();

    $this->actingAs($seller, 'sanctum')->getJson("/api/links/{$sold->id}")->assertStatus(403);
});

it('allows deleting a link that was never sold', function () {
    $admin = User::factory()->admin()->create();
    $link = DigitalLink::factory()->create();

    $this->actingAs($admin, 'sanctum')->deleteJson("/api/links/{$link->id}")->assertNoContent();
    expect(DigitalLink::find($link->id))->toBeNull();
});

it('blocks deleting a link that was already sold', function () {
    $admin = User::factory()->admin()->create();
    $link = DigitalLink::factory()->create();
    Sale::factory()->create(['digital_link_id' => $link->id]);
    $link->update(['state' => LinkState::Sold]);

    $this->actingAs($admin, 'sanctum')->deleteJson("/api/links/{$link->id}")->assertStatus(409);
    expect(DigitalLink::find($link->id))->not->toBeNull();
});

it('forbids a seller from deleting a link', function () {
    $seller = User::factory()->create();
    $link = DigitalLink::factory()->create();

    $this->actingAs($seller, 'sanctum')->deleteJson("/api/links/{$link->id}")->assertStatus(403);
});
