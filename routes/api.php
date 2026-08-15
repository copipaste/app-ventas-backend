<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CashClosingController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\GeminiOrderController;
use App\Http\Controllers\Api\GeminiWebhookController;
use App\Http\Controllers\Api\LinkController;
use App\Http\Controllers\Api\PurchaseController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

// Webhook de GeminiOffer — sin auth, verificación via HMAC-SHA256
Route::post('/gemini-webhook', GeminiWebhookController::class);

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/me', [AuthController::class, 'updateProfile']);
    Route::put('/me/password', [AuthController::class, 'updatePassword']);

    Route::get('/links', [LinkController::class, 'index']);
    Route::get('/links/{link}', [LinkController::class, 'show']);
    Route::post('/links/{link}/sell', [LinkController::class, 'sell']);
    Route::post('/links/{link}/reserve', [LinkController::class, 'reserve']);

    Route::get('/sales', [SaleController::class, 'index']);
    Route::get('/sales/{sale}', [SaleController::class, 'show']);
    Route::get('/sales/{sale}/receipt', [SaleController::class, 'receipt']);

    Route::get('/cash-closings/current-period', [CashClosingController::class, 'currentPeriod']);

    Route::get('/expenses', [ExpenseController::class, 'index']);
    Route::post('/expenses', [ExpenseController::class, 'store']);
    Route::put('/expenses/{expense}', [ExpenseController::class, 'update']);
    Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy']);
    Route::get('/expenses/{expense}/receipt', [ExpenseController::class, 'receipt']);

    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/reports/sales', [ReportController::class, 'sales']);
    Route::get('/reports/expenses', [ReportController::class, 'expenses']);

    Route::middleware('role:admin')->group(function () {
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::put('/users/{user}', [UserController::class, 'update']);
        Route::delete('/users/{user}', [UserController::class, 'destroy']);
        Route::patch('/users/{user}/toggle-active', [UserController::class, 'toggleActive']);
        Route::patch('/users/{user}/reset-password', [UserController::class, 'resetPassword']);

        Route::post('/links', [LinkController::class, 'store']);
        Route::put('/links/{link}', [LinkController::class, 'update']);
        Route::delete('/links/{link}', [LinkController::class, 'destroy']);

        Route::post('/sales/{sale}/cancel', [SaleController::class, 'cancel']);

        Route::get('/purchases', [PurchaseController::class, 'index']);
        Route::post('/purchases', [PurchaseController::class, 'store']);
        Route::put('/purchases/{purchase}', [PurchaseController::class, 'update']);
        Route::delete('/purchases/{purchase}', [PurchaseController::class, 'destroy']);
        Route::get('/purchases/{purchase}/receipt', [PurchaseController::class, 'receipt']);

        Route::get('/cash-closings', [CashClosingController::class, 'index']);
        Route::get('/cash-closings/preview', [CashClosingController::class, 'preview']);
        Route::post('/cash-closings', [CashClosingController::class, 'store']);

        Route::get('/gemini/balance', [GeminiOrderController::class, 'balance']);
        Route::get('/gemini/stats', [GeminiOrderController::class, 'stats']);
        Route::get('/gemini/history', [GeminiOrderController::class, 'history']);
        Route::post('/gemini/orders', [GeminiOrderController::class, 'store']);
        Route::post('/gemini/sync', [GeminiOrderController::class, 'sync']);
        Route::get('/gemini/orders/{geminiOrder}', [GeminiOrderController::class, 'show']);
    });
});
