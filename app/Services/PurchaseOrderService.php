<?php

namespace App\Services;

use App\Models\Partner;
use App\Models\PurchaseOrder;
use DomainException;
use Illuminate\Support\Facades\DB;

class PurchaseOrderService
{
    public function __construct(private NumberRangeService $numbers)
    {
    }

    /**
     * @param  array  $lines  [['material_variant_id' => 1, 'quantity' => 100, 'unit_price' => 120], ...]
     */
    public function create(Partner $vendor, array $lines): PurchaseOrder
    {
        if (! $vendor->is_vendor) {
            throw new DomainException("{$vendor->name} satıcı değil.");
        }

        if ($lines === []) {
            throw new DomainException('Sipariş en az bir kalem içermeli.');
        }

        foreach ($lines as $line) {
            if ($line['quantity'] <= 0 || $line['unit_price'] < 0) {
                throw new DomainException('Miktar sıfırdan büyük olmalı, fiyat eksi olamaz.');
            }
        }

        return DB::transaction(function () use ($vendor, $lines) {
            $order = PurchaseOrder::create([
                'number' => $this->numbers->next('PO'),
                'partner_id' => $vendor->id,
                'order_date' => today(),
                'status' => 'open',
            ]);

            $order->items()->createMany($lines);

            return $order;
        });
    }
}
