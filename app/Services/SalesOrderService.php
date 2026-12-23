<?php

namespace App\Services;

use App\Models\MaterialVariant;
use App\Models\Partner;
use App\Models\SalesOrder;
use DomainException;
use Illuminate\Support\Facades\DB;

class SalesOrderService
{
    public function __construct(private NumberRangeService $numbers)
    {
    }

    /**
     * @param  array  $lines  [['material_variant_id' => 1, 'quantity' => 50, 'unit_price' => 299.90], ...]
     * @param  string|null  $externalRef  Sipariş CRM'den geldiyse teklif numarası
     */
    public function create(Partner $customer, array $lines, ?string $externalRef = null): SalesOrder
    {
        if (! $customer->is_customer) {
            throw new DomainException("{$customer->name} müşteri değil.");
        }

        if ($lines === []) {
            throw new DomainException('Sipariş en az bir kalem içermeli.');
        }

        foreach ($lines as $line) {
            if ($line['quantity'] <= 0 || $line['unit_price'] <= 0) {
                throw new DomainException('Miktar ve fiyat sıfırdan büyük olmalı.');
            }
        }

        return DB::transaction(function () use ($customer, $lines, $externalRef) {
            $order = SalesOrder::create([
                'number' => $this->numbers->next('SO'),
                'partner_id' => $customer->id,
                'order_date' => today(),
                'status' => 'open',
                'external_ref' => $externalRef,
            ]);

            foreach ($lines as $line) {
                $variant = MaterialVariant::with('material')->findOrFail($line['material_variant_id']);

                $order->items()->create([
                    'material_variant_id' => $variant->id,
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'vat_rate' => $variant->material->vat_rate,
                ]);
            }

            return $order;
        });
    }
}
