<?php

namespace App\Services;

use App\Models\MaterialDocument;
use App\Models\MaterialVariant;
use App\Models\PurchaseOrder;
use App\Models\Warehouse;
use DomainException;
use Illuminate\Support\Facades\DB;

class GoodsReceiptService
{
    public function __construct(
        private NumberRangeService $numbers,
        private AccountingService $accounting,
    ) {
    }

    /**
     * Mal girişi (101).
     *
     * @param  array  $quantities  [sipariş kalemi id => gelen miktar]
     * @param  Warehouse|null  $warehouse  Malın gireceği depo, verilmezse merkez
     */
    public function post(PurchaseOrder $order, array $quantities, ?Warehouse $warehouse = null): MaterialDocument
    {
        $warehouse ??= Warehouse::main();

        if ($warehouse->type === 'transit') {
            throw new DomainException('Yoldaki stok depo olarak seçilemez.');
        }

        if ($quantities === []) {
            throw new DomainException('Mal girişi en az bir kalem içermeli.');
        }

        return DB::transaction(function () use ($order, $quantities, $warehouse) {
            $order = PurchaseOrder::lockForUpdate()->findOrFail($order->id);

            $document = MaterialDocument::create([
                'number' => $this->numbers->next('MD'),
                'movement_type' => '101',
                'posting_date' => today(),
                'purchase_order_id' => $order->id,
            ]);

            $value = 0;

            foreach ($quantities as $itemId => $quantity) {
                $item = $order->items()->findOrFail($itemId);
                $remaining = $item->quantity - $item->receivedQuantity();

                if ($quantity <= 0 || $quantity > $remaining) {
                    throw new DomainException("Geçersiz miktar: $quantity. Kalan: $remaining.");
                }

                $document->items()->create([
                    'material_variant_id' => $item->material_variant_id,
                    'purchase_order_item_id' => $item->id,
                    'warehouse_id' => $warehouse->id,
                    'quantity' => $quantity,
                    'unit_cost' => $item->unit_price,
                ]);

                $value += $quantity * (float) $item->unit_price;
            }

            // Bedelsiz malda (değer 0) muhasebe kaydı oluşmaz.
            if ($value > 0) {
                $this->accounting->post("Mal girişi {$document->number}", $document, [
                    ['account' => '153', 'debit' => $value],
                    ['account' => '329.01', 'credit' => $value],
                ]);
            }

            $order->refreshStatus();

            return $document;
        });
    }

    /** Mal girişi iptali (102): silmez, eksi miktarla yeni belge açar. */
    public function reverse(MaterialDocument $original): MaterialDocument
    {
        return DB::transaction(function () use ($original) {
            $order = PurchaseOrder::lockForUpdate()->find($original->purchase_order_id);

            if ($original->movement_type !== '101' || $order === null) {
                throw new DomainException('Sadece mal girişi belgesi iptal edilebilir.');
            }

            if (MaterialDocument::where('reversed_document_id', $original->id)->exists()) {
                throw new DomainException('Bu belge zaten iptal edilmiş.');
            }

            $document = MaterialDocument::create([
                'number' => $this->numbers->next('MD'),
                'movement_type' => '102',
                'posting_date' => today(),
                'purchase_order_id' => $order->id,
                'reversed_document_id' => $original->id,
            ]);

            foreach ($original->items()->get() as $item) {
                $variant = MaterialVariant::lockForUpdate()->findOrFail($item->material_variant_id);

                if ($variant->stock($item->warehouse) < $item->quantity) {
                    throw new DomainException("{$variant->sku}: {$item->warehouse->name} stoğu iptal için yetersiz.");
                }

                $orderItem = $order->items()->findOrFail($item->purchase_order_item_id);

                if ($orderItem->receivedQuantity() - $item->quantity < $orderItem->invoicedQuantity()) {
                    throw new DomainException('Faturası gelmiş mal girişi iptal edilemez.');
                }

                $document->items()->create([
                    'material_variant_id' => $item->material_variant_id,
                    'purchase_order_item_id' => $item->purchase_order_item_id,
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
