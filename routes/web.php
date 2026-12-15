<?php

use App\Http\Controllers\PageController;
use App\Http\Controllers\PurchaseOrderController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PageController::class, 'dashboard'])->name('dashboard');
Route::get('/stok', [PageController::class, 'stock'])->name('stock');
Route::get('/muhasebe', [PageController::class, 'accounting'])->name('accounting');

Route::get('/siparisler', [PurchaseOrderController::class, 'index'])->name('orders.index');
Route::get('/siparisler/yeni', [PurchaseOrderController::class, 'create'])->name('orders.create');
Route::post('/siparisler', [PurchaseOrderController::class, 'store'])->name('orders.store');
Route::get('/siparisler/{order}', [PurchaseOrderController::class, 'show'])->name('orders.show');
Route::post('/siparisler/{order}/mal-girisi', [PurchaseOrderController::class, 'receive'])->name('orders.receive');
Route::post('/siparisler/{order}/fatura', [PurchaseOrderController::class, 'invoice'])->name('orders.invoice');
Route::post('/malzeme-belgeleri/{document}/iptal', [PurchaseOrderController::class, 'reverse'])->name('documents.reverse');
