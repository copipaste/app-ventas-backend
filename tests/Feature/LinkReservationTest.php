<?php

use App\Enums\LinkState;
use App\Models\DigitalLink;
use App\Models\User;

it('reserves an available link for the requesting seller', function () {
    $seller = User::factory()->create();
    $link = DigitalLink::factory()->create();

    $response = $this->actingAs($seller, 'sanctum')->postJson("/api/links/{$link->id}/reserve");

    $response->assertOk();
    expect($link->fresh()->state)->toBe(LinkState::Reserved);
    expect($link->fresh()->reserved_by)->toBe($seller->id);
    expect($link->fresh()->reserved_at)->not->toBeNull();
});

it('lets the same seller renew their own reservation', function () {
    $seller = User::factory()->create();
    $link = DigitalLink::factory()->reserved()->create(['reserved_by' => null]);
    $link->update(['reserved_by' => $seller->id, 'reserved_at' => now()->subMinutes(20)]);

    $this->actingAs($seller, 'sanctum')->postJson("/api/links/{$link->id}/reserve")->assertOk();

    expect($link->fresh()->reserved_at->diffInMinutes(now()))->toBeLessThan(1);
});

it('rejects reserving a link that another seller already reserved', function () {
    $sellerA = User::factory()->create();
    $sellerB = User::factory()->create();
    $link = DigitalLink::factory()->reserved()->create(['reserved_by' => $sellerA->id, 'reserved_at' => now()]);

    $this->actingAs($sellerB, 'sanctum')->postJson("/api/links/{$link->id}/reserve")->assertStatus(403);

    expect($link->fresh()->reserved_by)->toBe($sellerA->id);
});

it('lets a different seller reserve a link whose reservation already expired', function () {
    $sellerA = User::factory()->create();
    $sellerB = User::factory()->create();
    $link = DigitalLink::factory()->reserved()->create([
        'reserved_by' => $sellerA->id,
        'reserved_at' => now()->subMinutes(31),
    ]);

    $this->actingAs($sellerB, 'sanctum')->postJson("/api/links/{$link->id}/reserve")->assertOk();

    expect($link->fresh()->reserved_by)->toBe($sellerB->id);
});

it('blocks selling a link that another seller currently has reserved', function () {
    $sellerA = User::factory()->create();
    $sellerB = User::factory()->create();
    $link = DigitalLink::factory()->reserved()->create(['reserved_by' => $sellerA->id, 'reserved_at' => now()]);

    $this->actingAs($sellerB, 'sanctum')->postJson("/api/links/{$link->id}/sell", [
        'price' => 30,
    ])->assertStatus(409);
});

it('lets the reserving seller sell their own reserved link', function () {
    $seller = User::factory()->create();
    $link = DigitalLink::factory()->reserved()->create(['reserved_by' => $seller->id, 'reserved_at' => now()]);

    $response = $this->actingAs($seller, 'sanctum')->postJson("/api/links/{$link->id}/sell", [
        'price' => 30,
    ]);

    $response->assertCreated();
    expect($link->fresh()->state)->toBe(LinkState::Sold);
    expect($link->fresh()->sold_by)->toBe($seller->id);
    expect($link->fresh()->reserved_by)->toBeNull();
});

it('lets any seller sell a link whose reservation already expired', function () {
    $sellerA = User::factory()->create();
    $sellerB = User::factory()->create();
    $link = DigitalLink::factory()->reserved()->create([
        'reserved_by' => $sellerA->id,
        'reserved_at' => now()->subMinutes(45),
    ]);

    $this->actingAs($sellerB, 'sanctum')->postJson("/api/links/{$link->id}/sell", [
        'price' => 30,
    ])->assertCreated();
});

it('shows a seller their own reserved link but hides links reserved by others', function () {
    $sellerA = User::factory()->create();
    $sellerB = User::factory()->create();
    DigitalLink::factory()->reserved()->create(['reserved_by' => $sellerA->id, 'reserved_at' => now()]);
    DigitalLink::factory()->reserved()->create(['reserved_by' => $sellerB->id, 'reserved_at' => now()]);
    DigitalLink::factory()->create();

    $response = $this->actingAs($sellerA, 'sanctum')->getJson('/api/links');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(2);
});

it('releases expired reservations back to available', function () {
    $link = DigitalLink::factory()->reserved()->create(['reserved_at' => now()->subMinutes(31)]);

    $released = DigitalLink::releaseExpiredReservations();

    expect($released)->toBe(1);
    expect($link->fresh()->state)->toBe(LinkState::Available);
    expect($link->fresh()->reserved_by)->toBeNull();
});

it('does not release a reservation that is still within its time window', function () {
    $link = DigitalLink::factory()->reserved()->create(['reserved_at' => now()->subMinutes(5)]);

    DigitalLink::releaseExpiredReservations();

    expect($link->fresh()->state)->toBe(LinkState::Reserved);
});

it('runs the artisan command to release expired reservations', function () {
    DigitalLink::factory()->reserved()->create(['reserved_at' => now()->subMinutes(31)]);

    $this->artisan('links:release-expired-reservations')->assertSuccessful();
});
