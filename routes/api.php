<?php

use App\Http\Controllers\Api\CrmController;
use App\Http\Middleware\VerifyCrmToken;
use Illuminate\Support\Facades\Route;

// Adreslerin başına /api kendiliğinden gelir.
Route::middleware([VerifyCrmToken::class, 'throttle:60,1'])->group(function () {
    Route::get('/products', [CrmController::class, 'products']);
    Route::post('/sales-orders', [CrmController::class, 'store']);
});
