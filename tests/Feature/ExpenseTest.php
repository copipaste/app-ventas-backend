<?php

use App\Models\Expense;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('lets a seller see only their own expenses', function () {
    $sellerA = User::factory()->create();
    $sellerB = User::factory()->create();
    Expense::factory()->create(['user_id' => $sellerA->id]);
    Expense::factory()->create(['user_id' => $sellerB->id]);

    $response = $this->actingAs($sellerA, 'sanctum')->getJson('/api/expenses');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
});

it('lets an admin see all expenses', function () {
    $admin = User::factory()->admin()->create();
    Expense::factory()->count(2)->create();

    $response = $this->actingAs($admin, 'sanctum')->getJson('/api/expenses');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(2);
});

it('registers an expense for the authenticated user', function () {
    $seller = User::factory()->create();

    $response = $this->actingAs($seller, 'sanctum')->postJson('/api/expenses', [
        'amount' => 25.5,
        'expense_date' => now()->toDateString(),
        'concept' => 'Hosting',
    ]);

    $response->assertCreated();
    expect(Expense::where('user_id', $seller->id)->exists())->toBeTrue();
});

it('rejects an expense amount of zero or less', function () {
    $seller = User::factory()->create();

    $this->actingAs($seller, 'sanctum')->postJson('/api/expenses', [
        'amount' => 0,
        'expense_date' => now()->toDateString(),
        'concept' => 'Hosting',
    ])->assertStatus(422);
});

it('stores an uploaded receipt and serves it only to the owner or admin', function () {
    Storage::fake('local');
    $seller = User::factory()->create();
    $otherSeller = User::factory()->create();

    $response = $this->actingAs($seller, 'sanctum')->post('/api/expenses', [
        'amount' => 40,
        'expense_date' => now()->toDateString(),
        'concept' => 'Compra de materiales',
        'receipt' => UploadedFile::fake()->image('receipt.jpg'),
    ]);

    $response->assertCreated();
    expect($response->json('has_receipt'))->toBeTrue();

    $expense = Expense::where('user_id', $seller->id)->firstOrFail();
    Storage::disk('local')->assertExists($expense->receipt_path);

    $this->actingAs($seller, 'sanctum')->get("/api/expenses/{$expense->id}/receipt")->assertOk();
    $this->actingAs($otherSeller, 'sanctum')->get("/api/expenses/{$expense->id}/receipt")->assertStatus(403);
});

it('rejects a receipt with an invalid file type', function () {
    Storage::fake('local');
    $seller = User::factory()->create();

    $this->actingAs($seller, 'sanctum')->post('/api/expenses', [
        'amount' => 40,
        'expense_date' => now()->toDateString(),
        'concept' => 'Compra',
        'receipt' => UploadedFile::fake()->create('script.exe', 10),
    ])->assertStatus(422);
});

it('filters expenses by a date range', function () {
    $admin = User::factory()->admin()->create();
    Expense::factory()->create(['expense_date' => '2026-01-05']);
    Expense::factory()->create(['expense_date' => '2026-02-10']);
    Expense::factory()->create(['expense_date' => '2026-03-20']);

    $response = $this->actingAs($admin, 'sanctum')->getJson('/api/expenses?from=2026-02-01&to=2026-02-28');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
});

it('searches expenses by concept', function () {
    $admin = User::factory()->admin()->create();
    Expense::factory()->create(['concept' => 'Hosting mensual']);
    Expense::factory()->create(['concept' => 'Dominio anual']);

    $response = $this->actingAs($admin, 'sanctum')->getJson('/api/expenses?search=hosting');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
});

it('paginates expenses at 20 per page', function () {
    $admin = User::factory()->admin()->create();
    Expense::factory()->count(25)->create();

    $response = $this->actingAs($admin, 'sanctum')->getJson('/api/expenses');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(20);
    expect($response->json('meta.last_page'))->toBe(2);
});

it('forbids a seller from deleting another sellers expense', function () {
    $sellerA = User::factory()->create();
    $sellerB = User::factory()->create();
    $expense = Expense::factory()->create(['user_id' => $sellerB->id]);

    $this->actingAs($sellerA, 'sanctum')->deleteJson("/api/expenses/{$expense->id}")->assertStatus(403);
});
