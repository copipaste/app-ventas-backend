<?php

use App\Enums\LinkState;
use App\Enums\SaleStatus;
use App\Models\AuditLog;
use App\Models\DigitalLink;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('sells an available link and marks it as sold', function () {
    $seller = User::factory()->create();
    $link = DigitalLink::factory()->create();

    $response = $this->actingAs($seller, 'sanctum')->postJson("/api/links/{$link->id}/sell", [
        'price' => 45.5,
        'observation' => 'Pagado por transferencia',
    ]);

    $response->assertCreated();
    expect($link->fresh()->state)->toBe(LinkState::Sold);
    expect($link->fresh()->sold_by)->toBe($seller->id);
    expect(AuditLog::where('action', 'sale.completed')->exists())->toBeTrue();
});

it('lets an admin sell a link too, not only sellers', function () {
    $admin = User::factory()->admin()->create();
    $link = DigitalLink::factory()->create();

    $this->actingAs($admin, 'sanctum')->postJson("/api/links/{$link->id}/sell", [
        'price' => 30,
    ])->assertCreated();
});

it('rejects selling a link that is already sold', function () {
    $seller = User::factory()->create();
    $link = DigitalLink::factory()->sold()->create();

    $this->actingAs($seller, 'sanctum')->postJson("/api/links/{$link->id}/sell", [
        'price' => 20,
    ])->assertStatus(409);
});

it('rejects a sale price of zero', function () {
    $seller = User::factory()->create();
    $link = DigitalLink::factory()->create();

    $this->actingAs($seller, 'sanctum')->postJson("/api/links/{$link->id}/sell", [
        'price' => 0,
    ])->assertStatus(422);
});

it('rejects a negative sale price', function () {
    $seller = User::factory()->create();
    $link = DigitalLink::factory()->create();

    $this->actingAs($seller, 'sanctum')->postJson("/api/links/{$link->id}/sell", [
        'price' => -10,
    ])->assertStatus(422);
});

it('does not let the same link be sold twice even when both requests start from the same available state', function () {
    $link = DigitalLink::factory()->create();
    $sellerA = User::factory()->create();
    $sellerB = User::factory()->create();

    // Ambos "vendedores" cargan el enlace de forma independiente mientras
    // todavía está disponible, simulando que lo ven al mismo tiempo.
    $linkForA = DigitalLink::find($link->id);
    $linkForB = DigitalLink::find($link->id);

    $responseA = $this->actingAs($sellerA, 'sanctum')->postJson("/api/links/{$linkForA->id}/sell", ['price' => 50]);
    $responseB = $this->actingAs($sellerB, 'sanctum')->postJson("/api/links/{$linkForB->id}/sell", ['price' => 60]);

    $responseA->assertCreated();
    $responseB->assertStatus(409);
    expect(Sale::count())->toBe(1);
    expect($link->fresh()->sold_by)->toBe($sellerA->id);
});

it('lets a seller see only their own sales', function () {
    $sellerA = User::factory()->create();
    $sellerB = User::factory()->create();
    Sale::factory()->create(['seller_id' => $sellerA->id]);
    Sale::factory()->create(['seller_id' => $sellerB->id]);

    $response = $this->actingAs($sellerA, 'sanctum')->getJson('/api/sales');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
});

it('searches sales by seller name', function () {
    $admin = User::factory()->admin()->create();
    $sellerA = User::factory()->create(['name' => 'Juana Perez']);
    $sellerB = User::factory()->create(['name' => 'Carlos Gomez']);
    Sale::factory()->create(['seller_id' => $sellerA->id]);
    Sale::factory()->create(['seller_id' => $sellerB->id]);

    $response = $this->actingAs($admin, 'sanctum')->getJson('/api/sales?search=Juana');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
});

it('paginates sales at 20 per page', function () {
    $admin = User::factory()->admin()->create();
    Sale::factory()->count(25)->create();

    $response = $this->actingAs($admin, 'sanctum')->getJson('/api/sales');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(20);
    expect($response->json('meta.last_page'))->toBe(2);
});

it('forbids a seller from viewing another sellers sale', function () {
    $sellerA = User::factory()->create();
    $sellerB = User::factory()->create();
    $sale = Sale::factory()->create(['seller_id' => $sellerB->id]);

    $this->actingAs($sellerA, 'sanctum')->getJson("/api/sales/{$sale->id}")->assertStatus(403);
});

it('lets an admin cancel a sale with a reason and revert the link to available', function () {
    $admin = User::factory()->admin()->create();
    $link = DigitalLink::factory()->sold()->create();
    $sale = Sale::factory()->create(['digital_link_id' => $link->id]);

    $response = $this->actingAs($admin, 'sanctum')->postJson("/api/sales/{$sale->id}/cancel", [
        'reason' => 'Cliente pidió reembolso',
    ]);

    $response->assertOk();
    expect($sale->fresh()->status)->toBe(SaleStatus::Cancelled);
    expect($sale->fresh()->cancelled_by)->toBe($admin->id);
    expect($link->fresh()->state)->toBe(LinkState::Available);
    expect($link->fresh()->sold_by)->toBeNull();
});

it('requires a reason to cancel a sale', function () {
    $admin = User::factory()->admin()->create();
    $sale = Sale::factory()->create();

    $this->actingAs($admin, 'sanctum')->postJson("/api/sales/{$sale->id}/cancel", [])->assertStatus(422);
});

it('forbids a seller from cancelling a sale', function () {
    $seller = User::factory()->create();
    $sale = Sale::factory()->create(['seller_id' => $seller->id]);

    $this->actingAs($seller, 'sanctum')->postJson("/api/sales/{$sale->id}/cancel", [
        'reason' => 'Intento no autorizado',
    ])->assertStatus(403);
});

it('lets a link be sold again after its previous sale for it was cancelled', function () {
    $admin = User::factory()->admin()->create();
    $link = DigitalLink::factory()->create();

    $firstSale = $this->actingAs($admin, 'sanctum')->postJson("/api/links/{$link->id}/sell", ['price' => 70]);
    $firstSale->assertCreated();

    $sale = Sale::where('digital_link_id', $link->id)->firstOrFail();
    $this->actingAs($admin, 'sanctum')->postJson("/api/sales/{$sale->id}/cancel", [
        'reason' => 'No vendio',
    ])->assertOk();

    expect($link->fresh()->state)->toBe(LinkState::Available);

    $seller = User::factory()->create();
    $secondSale = $this->actingAs($seller, 'sanctum')->postJson("/api/links/{$link->id}/sell", ['price' => 100]);

    $secondSale->assertCreated();
    expect($link->fresh()->state)->toBe(LinkState::Sold);
    expect($link->fresh()->sold_by)->toBe($seller->id);
    expect(Sale::where('digital_link_id', $link->id)->count())->toBe(2);
});

it('still blocks two completed sales existing at once for the same link at the database level', function () {
    $link = DigitalLink::factory()->create();
    Sale::factory()->create(['digital_link_id' => $link->id, 'status' => SaleStatus::Completed]);

    expect(fn () => Sale::factory()->create(['digital_link_id' => $link->id, 'status' => SaleStatus::Completed]))
        ->toThrow(QueryException::class);
});

it('blocks cancelling a sale that was already cancelled', function () {
    $admin = User::factory()->admin()->create();
    $sale = Sale::factory()->create(['status' => SaleStatus::Cancelled]);

    $this->actingAs($admin, 'sanctum')->postJson("/api/sales/{$sale->id}/cancel", [
        'reason' => 'Otro intento',
    ])->assertStatus(409);
});

it('stores an uploaded payment receipt when selling a link and serves it only to the owner or admin', function () {
    Storage::fake('local');
    $seller = User::factory()->create();
    $otherSeller = User::factory()->create();
    $link = DigitalLink::factory()->create();

    $response = $this->actingAs($seller, 'sanctum')->post("/api/links/{$link->id}/sell", [
        'price' => 50,
        'receipt' => UploadedFile::fake()->image('comprobante.jpg'),
    ]);

    $response->assertCreated();
    expect($response->json('has_receipt'))->toBeTrue();

    $sale = Sale::where('digital_link_id', $link->id)->firstOrFail();
    Storage::disk('local')->assertExists($sale->receipt_path);

    $this->actingAs($seller, 'sanctum')->get("/api/sales/{$sale->id}/receipt")->assertOk();
    $this->actingAs($otherSeller, 'sanctum')->get("/api/sales/{$sale->id}/receipt")->assertStatus(403);
});

it('sells a link without a receipt just fine', function () {
    $seller = User::factory()->create();
    $link = DigitalLink::factory()->create();

    $response = $this->actingAs($seller, 'sanctum')->postJson("/api/links/{$link->id}/sell", ['price' => 50]);

    $response->assertCreated();
    expect($response->json('has_receipt'))->toBeFalse();
});

it('rejects a sale receipt with an invalid file type', function () {
    Storage::fake('local');
    $seller = User::factory()->create();
    $link = DigitalLink::factory()->create();

    $this->actingAs($seller, 'sanctum')->post("/api/links/{$link->id}/sell", [
        'price' => 50,
        'receipt' => UploadedFile::fake()->create('script.exe', 10),
    ])->assertStatus(422);
});
