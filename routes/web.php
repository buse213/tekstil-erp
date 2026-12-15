<?php

use App\Http\Controllers\PageController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\SalesOrderController;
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

Route::get('/satislar', [SalesOrderController::class, 'index'])->name('sales.index');
Route::get('/satislar/yeni', [SalesOrderController::class, 'create'])->name('sales.create');
Route::post('/satislar', [SalesOrderController::class, 'store'])->name('sales.store');
Route::get('/satislar/{order}', [SalesOrderController::class, 'show'])->name('sales.show');
Route::post('/satislar/{order}/sevkiyat', [SalesOrderController::class, 'deliver'])->name('sales.deliver');
Route::post('/satislar/{order}/fatura', [SalesOrderController::class, 'invoice'])->name('sales.invoice');
Route::post('/sevkiyatlar/{document}/iptal', [SalesOrderController::class, 'reverse'])->name('deliveries.reverse');
