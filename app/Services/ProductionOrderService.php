<?php

namespace App\Services;

use App\Models\MaterialDocument;
use App\Models\MaterialVariant;
use App\Models\ProductionOrder;
use App\Models\Warehouse;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Üretim emri ERP'de açılır, fabrikada (MES) üretilir, biten ürün stoğa girer. */
class ProductionOrderService
{
    public function __construct(
        private NumberRangeService $numbers,
        private AccountingService $accounting,
    ) {
    }

    public function create(MaterialVariant $variant, int $quantity, float $unitCost, CarbonInterface $dueDate): ProductionOrder
    {
        if ($quantity <= 0 || $unitCost <= 0) {
            throw new DomainException('Miktar ve birim maliyet sıfırdan büyük olmalı.');
        }

        if (! $variant->is_active) {
            throw new DomainException("{$variant->sku} pasif, üretilemez.");
        }

        return DB::transaction(fn () => ProductionOrder::create([
            'number' => $this->numbers->next('PR'),
            'material_variant_id' => $variant->id,
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
            'due_date' => $dueDate,
            'status' => 'open',
        ]));
    }

    /** Üretimden giriş (101): biten ürün merkez depoya girer. */
    public function complete(ProductionOrder $order, int $quantity): ProductionOrder
    {
        return DB::transaction(function () use ($order, $quantity) {
            $order = ProductionOrder::lockForUpdate()->findOrFail($order->id);

            // MES aynı bildirimi tekrar gönderirse stok ikinci kez artmaz.
            if ($order->status === 'completed') {
                return $order;
            }

            if ($quantity <= 0 || $quantity > $order->quantity) {
                throw new DomainException("Geçersiz miktar: $quantity. Emir miktarı: {$order->quantity}.");
            }

            $document = MaterialDocument::create([
                'number' => $this->numbers->next('MD'),
                'movement_type' => '101',
                'posting_date' => today(),
                'production_order_id' => $order->id,
            ]);

            $document->items()->create([
                'material_variant_id' => $order->material_variant_id,
                'warehouse_id' => Warehouse::main()->id,
                'quantity' => $quantity,
                'unit_cost' => $order->unit_cost,
            ]);

            $value = $quantity * (float) $order->unit_cost;

            $this->accounting->post("Üretimden giriş {$order->number}", $document, [
                ['account' => '153', 'debit' => $value],
                ['account' => '151', 'credit' => $value],
            ]);

            $order->update(['status' => 'completed', 'completed_quantity' => $quantity]);

            return $order;
        });
    }
}
