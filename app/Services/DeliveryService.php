<?php

namespace App\Services;

use App\Models\MaterialDocument;
use App\Models\MaterialVariant;
use App\Models\SalesOrder;
use App\Models\Warehouse;
use DomainException;
use Illuminate\Support\Facades\DB;

class DeliveryService
{
    public function __construct(
        private NumberRangeService $numbers,
        private AccountingService $accounting,
    ) {
    }

    /**
     * Sevkiyat (601): stok düşer, maliyet 621 hesabına yazılır.
     *
     * @param  array  $quantities  [sipariş kalemi id => sevk miktarı]
     * @param  Warehouse|null  $warehouse  Malın çıkacağı depo, verilmezse merkez
     */
    public function post(SalesOrder $order, array $quantities, ?Warehouse $warehouse = null): MaterialDocument
    {
        $warehouse ??= Warehouse::main();

        if ($warehouse->type === 'transit') {
            throw new DomainException('Yoldaki stok depo olarak seçilemez.');
        }

        if ($quantities === []) {
            throw new DomainException('Sevkiyat en az bir kalem içermeli.');
        }

        return DB::transaction(function () use ($order, $quantities, $warehouse) {
            $order = SalesOrder::lockForUpdate()->findOrFail($order->id);

            $document = MaterialDocument::create([
                'number' => $this->numbers->next('MD'),
                'movement_type' => '601',
                'posting_date' => today(),
                'sales_order_id' => $order->id,
            ]);

            $cost = 0;

            foreach ($quantities as $itemId => $quantity) {
                $item = $order->items()->findOrFail($itemId);
                $remaining = $item->quantity - $item->deliveredQuantity();

                if ($quantity <= 0 || $quantity > $remaining) {
                    throw new DomainException("Geçersiz miktar: $quantity. Kalan: $remaining.");
                }

                // Satırı kilitle: iki kişi aynı son ürünü satamasın.
                $variant = MaterialVariant::lockForUpdate()->findOrFail($item->material_variant_id);

                $available = $variant->stock($warehouse);

                if ($available < $quantity) {
                    throw new DomainException("{$variant->sku}: {$warehouse->name} stoğu yetersiz. Mevcut: $available.");
                }

                $unitCost = $variant->averageCost();

                $document->items()->create([
                    'material_variant_id' => $variant->id,
                    'sales_order_item_id' => $item->id,
                    'warehouse_id' => $warehouse->id,
                    'quantity' => -$quantity,
                    'unit_cost' => $unitCost,
                ]);

                $cost += $quantity * $unitCost;
            }

            if ($cost > 0) {
                $this->accounting->post("Sevkiyat {$document->number}", $document, [
                    ['account' => '621', 'debit' => $cost],
                    ['account' => '153', 'credit' => $cost],
                ]);
            }

            $order->refreshStatus();

            return $document;
        });
    }

    /** Sevkiyat iptali (602): mal, çıktığı maliyetle stoğa geri girer. */
    public function reverse(MaterialDocument $original): MaterialDocument
    {
        return DB::transaction(function () use ($original) {
            $order = SalesOrder::lockForUpdate()->find($original->sales_order_id);

            if ($original->movement_type !== '601' || $order === null) {
                throw new DomainException('Sadece sevkiyat belgesi iptal edilebilir.');
            }

            if (MaterialDocument::where('reversed_document_id', $original->id)->exists()) {
                throw new DomainException('Bu belge zaten iptal edilmiş.');
            }

            $document = MaterialDocument::create([
                'number' => $this->numbers->next('MD'),
                'movement_type' => '602',
                'posting_date' => today(),
                'sales_order_id' => $order->id,
                'reversed_document_id' => $original->id,
            ]);

            foreach ($original->items()->get() as $item) {
                $orderItem = $order->items()->findOrFail($item->sales_order_item_id);

                // $item->quantity eksi olduğu için toplamak, sevk edileni azaltır.
                if ($orderItem->deliveredQuantity() + $item->quantity < $orderItem->invoicedQuantity()) {
                    throw new DomainException('Faturası kesilmiş sevkiyat iptal edilemez.');
                }

                $document->items()->create([
                    'material_variant_id' => $item->material_variant_id,
                    'sales_order_item_id' => $item->sales_order_item_id,
                    'warehouse_id' => $item->warehouse_id,
                    'quantity' => -$item->quantity,
                    'unit_cost' => $item->unit_cost,
                ]);
            }

            if ($original->journalEntry) {
                $this->accounting->reverse($original->journalEntry, $document);
            }

            $order->refreshStatus();

            return $document;
        });
    }
}
