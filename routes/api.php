<?php

use App\Http\Controllers\Api\HoldController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentWebhookController;
use App\Http\Controllers\Api\ProductController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// Product endpoint
Route::get('/products/{id}', [ProductController::class, 'show']);

// Hold endpoints
Route::post('/holds', [HoldController::class, 'store']);

// Order endpoints
Route::post('/orders', [OrderController::class, 'store']);
Route::get('/orders/{id}', [OrderController::class, 'show']);

// Payment webhook endpoint
Route::post('/payments/webhook', [PaymentWebhookController::class, 'handle']);
