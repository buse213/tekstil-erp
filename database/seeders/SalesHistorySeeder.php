<?php

namespace Database\Seeders;

use App\Models\MaterialVariant;
use App\Models\Partner;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CashRegisterService;
use App\Services\GoodsReceiptService;
use App\Services\PurchaseOrderService;
use App\Services\SupplierInvoiceService;
use App\Services\TransferService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Tahmin için 4 haftalık mağaza satışı üretir. Var olan veriyi silmez, bir kez çalışır. */
class SalesHistorySeeder extends Seeder
{
    private const INVOICE = 'ORN-GECMIS-1';

    // Haftalık satış adetleri, en eskiden en yeniye.
    private const SALES = [
        'MGZ1' => ['TSH-001-M-SYH' => [4, 6, 8, 10], 'TSH-001-L-BYZ' => [5, 5, 5, 5]],
        'MGZ2' => ['TSH-001-M-SYH' => [3, 3, 2, 2], 'TSH-001-L-BYZ' => [2, 4, 6, 8]],
    ];

    public function run(
        PurchaseOrderService $orders,
        GoodsReceiptService $receipts,
        SupplierInvoiceService $invoices,
        TransferService $transfers,
        CashRegisterService $registers,
    ): void {
        if (SupplierInvoice::where('vendor_invoice_number', self::INVOICE)->exists()) {
            $this->command?->warn('Satış geçmişi zaten yüklenmiş.');

            return;
        }

        $variants = MaterialVariant::whereIn('sku', ['TSH-001-M-SYH', 'TSH-001-L-BYZ'])->get()->keyBy('sku');
        $stores = Warehouse::where('type', 'store')->get()->keyBy('code');
        $cashier = User::where('email', 'cashier@mini-erp.test')->firstOrFail();

        try {
            DB::transaction(function () use ($orders, $receipts, $invoices, $transfers, $registers, $variants, $stores, $cashier) {
                // Servisler "bugün"ü kullanır: saati geri alınca belgeler geçmiş tarihli oluşur.
                $this->travelTo(27);

                $order = $orders->create(Partner::where('code', 'BP-001')->firstOrFail(), [
                    ['material_variant_id' => $variants['TSH-001-M-SYH']->id, 'quantity' => 52, 'unit_price' => 120],
                    ['material_variant_id' => $variants['TSH-001-L-BYZ']->id, 'quantity' => 74, 'unit_price' => 110],
                ]);
                $items = $order->items()->get();
                $receipts->post($order, $items->pluck('quantity', 'id')->all());
                $invoices->post($order, self::INVOICE, $items->mapWithKeys(fn ($item) => [
                    $item->id => ['quantity' => $item->quantity, 'unit_price' => (float) $item->unit_price],
                ])->all());

                foreach (self::SALES as $code => $products) {
                    $transfers->receive($transfers->ship(Warehouse::main(), $stores[$code], collect($products)
                        ->map(fn (array $weeks, string $sku) => [
                            'material_variant_id' => $variants[$sku]->id,
                            'quantity' => array_sum($weeks) + 2, // rafta 2 adet kalsın
                        ])->values()->all()));
                }

                foreach ([24, 17, 10, 3] as $week => $daysAgo) {
                    $this->travelTo($daysAgo);

                    foreach (self::SALES as $code => $products) {
                        $session = $registers->open($stores[$code], $cashier, 500);

                        foreach ($products as $sku => $weeks) {
                            $registers->sell($session, [
                                ['material_variant_id' => $variants[$sku]->id, 'quantity' => $weeks[$week]],
                            ], 'cash');
                        }

                        $registers->close($session, $cashier, $session->calculateExpectedCash());
                    }
                }
            });
        } finally {
            Carbon::setTestNow(); // saati bugüne döndür
        }

        $this->command?->info('4 haftalık mağaza satışı eklendi.');
    }

    private function travelTo(int $daysAgo): void
    {
        Carbon::setTestNow();
        Carbon::setTestNow(today()->subDays($daysAgo)->setTime(15, 0));
    }
}
