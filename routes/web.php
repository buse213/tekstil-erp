<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\CashRegisterController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProductionOrderController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\RefundRequestController;
use App\Http\Controllers\ReplenishmentController;
use App\Http\Controllers\SalesOrderController;
use App\Http\Controllers\StockCountController;
use App\Http\Controllers\TransferController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/giris', [LoginController::class, 'show'])->name('login');
    // Deneme sınırı AppServiceProvider içinde tanımlı (şifre tahmin saldırısına karşı).
    Route::post('/giris', [LoginController::class, 'login'])->middleware('throttle:login')->name('login.store');
});

// Buradan sonrası için giriş yapmış olmak şart.
Route::middleware('auth')->group(function () {
    Route::post('/cikis', [LoginController::class, 'logout'])->name('logout');

    Route::get('/', [PageController::class, 'dashboard'])->name('dashboard');
    Route::get('/stok', [PageController::class, 'stock'])->name('stock');
    Route::get('/muhasebe', [PageController::class, 'accounting'])->middleware('can:view-accounting')->name('accounting');

    Route::get('/islem-gecmisi', [AuditLogController::class, 'index'])->middleware('can:view-audit-log')->name('audit');

    Route::controller(PaymentController::class)->middleware('can:record-payment')->group(function () {
        Route::get('/odemeler', 'index')->name('payments');
        Route::post('/odemeler/satici/{invoice}', 'paySupplier')->name('payments.pay');
        Route::post('/odemeler/{payment}/iptal', 'reverse')->name('payments.reverse');
        Route::post('/odemeler/musteri/{invoice}', 'collectFromCustomer')->name('payments.collect');
    });

    Route::controller(TransferController::class)->group(function () {
        Route::get('/transferler', 'index')->name('transfers.index');
        Route::get('/transferler/yeni', 'create')->middleware('can:transfer-stock')->name('transfers.create');
        Route::post('/transferler', 'store')->middleware('can:transfer-stock')->name('transfers.store');
        Route::get('/transferler/{transfer}', 'show')->name('transfers.show');
        Route::post('/transferler/{transfer}/teslim', 'receive')->middleware('can:transfer-stock')->name('transfers.receive');
        Route::post('/transferler/{transfer}/iptal', 'cancel')->middleware('can:transfer-stock')->name('transfers.cancel');
    });

    Route::controller(ReplenishmentController::class)->middleware('can:transfer-stock')->group(function () {
        Route::get('/ikmal', 'index')->name('replenishment');
        Route::post('/ikmal', 'store')->name('replenishment.store');
    });

    Route::controller(StockCountController::class)->group(function () {
        Route::get('/sayimlar', 'index')->name('counts.index');
        Route::post('/sayimlar', 'store')->middleware('can:count-stock')->name('counts.store');
        Route::get('/sayimlar/{count}', 'show')->name('counts.show');
        Route::post('/sayimlar/{count}/miktarlar', 'enter')->middleware('can:count-stock')->name('counts.enter');
        Route::post('/sayimlar/{count}/isle', 'post')->middleware('can:post-stock-count')->name('counts.post');
        Route::post('/sayimlar/{count}/iptal', 'cancel')->middleware('can:post-stock-count')->name('counts.cancel');
    });

    Route::controller(RefundRequestController::class)->middleware('can:view-registers')->group(function () {
        Route::get('/iade-istekleri', 'index')->name('refund-requests.index');
        Route::post('/iade-istekleri/{refundRequest}/onayla', 'approve')->middleware('can:approve-refund')->name('refund-requests.approve');
        Route::post('/iade-istekleri/{refundRequest}/reddet', 'reject')->middleware('can:approve-refund')->name('refund-requests.reject');
    });

    Route::controller(CashRegisterController::class)->middleware('can:view-registers')->group(function () {
        Route::get('/kasalar', 'index')->name('registers.index');
        Route::post('/kasalar', 'store')->middleware('can:operate-register')->name('registers.store');
        Route::get('/kasalar/{session}', 'show')->name('registers.show');
        Route::post('/kasalar/{session}/satis', 'sell')->middleware('can:operate-register')->name('registers.sell');
        Route::get('/kasalar/{session}/iade', 'refundForm')->middleware('can:operate-register')->name('registers.refund.form');
        Route::post('/kasalar/{session}/iade/{sale}', 'refund')->middleware('can:operate-register')->name('registers.refund');
        Route::post('/kasalar/{session}/kapat', 'close')->middleware('can:operate-register')->name('registers.close');
    });

    Route::controller(PurchaseOrderController::class)->group(function () {
        Route::get('/siparisler', 'index')->name('orders.index');
        Route::get('/siparisler/yeni', 'create')->middleware('can:create-purchase-order')->name('orders.create');
        Route::post('/siparisler', 'store')->middleware('can:create-purchase-order')->name('orders.store');
        Route::get('/siparisler/{order}', 'show')->name('orders.show');
        Route::post('/siparisler/{order}/mal-girisi', 'receive')->middleware('can:receive-goods')->name('orders.receive');
        Route::post('/siparisler/{order}/fatura', 'invoice')->middleware('can:enter-supplier-invoice')->name('orders.invoice');
        Route::post('/satici-faturalari/{invoice}/iptal', 'reverseInvoice')->middleware('can:enter-supplier-invoice')->name('supplier-invoices.reverse');
        Route::post('/malzeme-belgeleri/{document}/iptal', 'reverse')->middleware('can:receive-goods')->name('documents.reverse');
    });

    Route::controller(ProductionOrderController::class)->group(function () {
        Route::get('/uretim', 'index')->name('production.index');
        Route::post('/uretim', 'store')->middleware('can:create-production-order')->name('production.store');
    });

    Route::controller(SalesOrderController::class)->group(function () {
        Route::get('/satislar', 'index')->name('sales.index');
        Route::get('/satislar/yeni', 'create')->middleware('can:create-sales-order')->name('sales.create');
        Route::post('/satislar', 'store')->middleware('can:create-sales-order')->name('sales.store');
        Route::get('/satislar/{order}', 'show')->name('sales.show');
        Route::post('/satislar/{order}/sevkiyat', 'deliver')->middleware('can:deliver-goods')->name('sales.deliver');
        Route::post('/satislar/{order}/fatura', 'invoice')->middleware('can:issue-customer-invoice')->name('sales.invoice');
        Route::post('/musteri-faturalari/{invoice}/iptal', 'reverseInvoice')->middleware('can:issue-customer-invoice')->name('customer-invoices.reverse');
        Route::post('/sevkiyatlar/{document}/iptal', 'reverse')->middleware('can:deliver-goods')->name('deliveries.reverse');
    });
});
