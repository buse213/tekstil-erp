<?php

namespace Database\Seeders;

use App\Models\MaterialVariant;
use App\Models\Partner;
use App\Services\GoodsReceiptService;
use App\Services\PurchaseOrderService;
use App\Services\SupplierInvoiceService;
use Illuminate\Database\Seeder;

class PurchaseDemoSeeder extends Seeder
{
    public function run(
        PurchaseOrderService $orders,
        GoodsReceiptService $receipts,
        SupplierInvoiceService $invoices,
    ): void {
        $variant = MaterialVariant::where('sku', 'TSH-001-M-SYH')->firstOrFail();
        $vendor = Partner::where('code', 'BP-001')->firstOrFail();

        $order = $orders->create($vendor, [
            ['material_variant_id' => $variant->id, 'quantity' => 100, 'unit_price' => 120],
        ]);
        $itemId = $order->items()->firstOrFail()->id;

        $receipts->post($order, [$itemId => 60]);
        $second = $receipts->post($order, [$itemId => 40]);
        $receipts->reverse($second);

        $invoice = $invoices->post($order, 'ORN2026000000001', [
            $itemId => ['quantity' => 60, 'unit_price' => 120],
        ]);

        $this->command->info("{$variant->sku} stok: {$variant->stock()}, sipariş: {$order->fresh()->status}");
        $this->command->info("Fatura {$invoice->number}: {$invoice->gross_amount} TL");
    }
}
