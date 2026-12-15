<?php

namespace App\Services;

use App\Models\CustomerInvoice;
use App\Models\SalesOrder;
use DomainException;
use Illuminate\Support\Facades\DB;

class CustomerInvoiceService
{
    public function __construct(
        private NumberRangeService $numbers,
        private AccountingService $accounting,
    ) {
    }

    /** Sevk edilmiş ama faturası kesilmemiş her şeyi faturalar (SAP: VF01). */
    public function post(SalesOrder $order): CustomerInvoice
    {
        return DB::transaction(function () use ($order) {
            $order = SalesOrder::lockForUpdate()->findOrFail($order->id);

            $net = 0;
            $vat = 0;
            $items = [];

            foreach ($order->items()->get() as $item) {
                $quantity = $item->deliveredQuantity() - $item->invoicedQuantity();

                if ($quantity <= 0) {
                    continue;
                }

                $lineNet = round($quantity * (float) $item->unit_price, 2);

                $net += $lineNet;
                $vat += round($lineNet * (float) $item->vat_rate / 100, 2);

                $items[] = [
                    'sales_order_item_id' => $item->id,
                    'quantity' => $quantity,
                    'unit_price' => $item->unit_price,
                    'vat_rate' => $item->vat_rate,
                ];
            }

            if ($items === []) {
                throw new DomainException('Faturalanacak sevkiyat yok.');
            }

            $net = round($net, 2);
            $vat = round($vat, 2);
            $gross = round($net + $vat, 2);

            $invoice = CustomerInvoice::create([
                'number' => $this->numbers->next('CI'),
                'partner_id' => $order->partner_id,
                'sales_order_id' => $order->id,
                'posting_date' => today(),
                'net_amount' => $net,
                'vat_amount' => $vat,
                'gross_amount' => $gross,
            ]);

            $invoice->items()->createMany($items);

            $journal = [
                ['account' => '120', 'debit' => $gross],
                ['account' => '600', 'credit' => $net],
            ];

            if ($vat > 0) {
                $journal[] = ['account' => '391', 'credit' => $vat];
            }

            $this->accounting->post("Müşteri faturası {$invoice->number}", $invoice, $journal);

            return $invoice;
        });
    }
}
