<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\WhatsappDraftController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\AuthController;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

Route::get('/products', [ProductController::class, 'index']);
Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/products/{product}', [ProductController::class, 'show']);
Route::get('/categories/{category}', [CategoryController::class, 'show']);
Route::get('/events', [EventController::class, 'index']);
Route::get('/events/{event}', [EventController::class, 'show']);
Route::get('/orders/track/{token}', [OrderController::class, 'track']);
Route::post('/whatsapp-drafts', [WhatsappDraftController::class, 'store'])->middleware('throttle:10,1');

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');

Route::middleware(['auth:sanctum', 'isAdmin'])->group(function () {
    Route::apiResource('products', ProductController::class)->except(['index', 'show']);
    Route::post('/products/{id}/restore', [ProductController::class, 'restore']);
    Route::post('/products/{id}/stock', [ProductController::class, 'updateStock']);
    Route::apiResource('categories', CategoryController::class)->except(['index', 'show']);
    Route::apiResource('events', EventController::class)->except(['index', 'show']);
    Route::post('/events/{id}/restore', [EventController::class, 'restore']);
    Route::apiResource('orders', OrderController::class);
    Route::apiResource('whatsapp-drafts', WhatsappDraftController::class)->except('store')->parameters(['whatsapp-drafts' => 'whatsappDraft']); //Ensuring id parameter name is consistent
});
