<?php

use App\Http\Controllers\Api\CrmController;
use App\Http\Controllers\Api\MesController;
use App\Http\Middleware\VerifyCrmToken;
use App\Http\Middleware\VerifyMesToken;
use Illuminate\Support\Facades\Route;

// Adreslerin başına /api kendiliğinden gelir.
Route::middleware([VerifyCrmToken::class, 'throttle:60,1'])->group(function () {
    Route::get('/products', [CrmController::class, 'products']);
    Route::post('/sales-orders', [CrmController::class, 'store']);
});

Route::middleware([VerifyMesToken::class, 'throttle:60,1'])->group(function () {
    Route::get('/production-orders', [MesController::class, 'index']);
    Route::post('/production-orders/{order:number}/complete', [MesController::class, 'complete']);
});
