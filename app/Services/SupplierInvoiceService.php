<?php

namespace App\Services;

use App\Models\PurchaseOrder;
use App\Models\SupplierInvoice;
use DomainException;
use Illuminate\Support\Facades\DB;

class SupplierInvoiceService
{
    public function __construct(
        private NumberRangeService $numbers,
        private AccountingService $accounting,
    ) {
    }

    /**
     * Satıcı faturası (SAP: MIRO).
     *
     * @param  array  $lines  [sipariş kalemi id => ['quantity' => 60, 'unit_price' => 120]]
     */
    public function post(PurchaseOrder $order, string $vendorInvoiceNumber, array $lines): SupplierInvoice
    {
        if ($lines === []) {
            throw new DomainException('Fatura en az bir kalem içermeli.');
        }

        return DB::transaction(function () use ($order, $vendorInvoiceNumber, $lines) {
            $order = PurchaseOrder::lockForUpdate()->findOrFail($order->id);

            $exists = SupplierInvoice::where('partner_id', $order->partner_id)
                ->where('vendor_invoice_number', $vendorInvoiceNumber)
                ->exists();

            if ($exists) {
                throw new DomainException("$vendorInvoiceNumber numaralı fatura zaten girilmiş.");
            }

            $net = 0;
            $vat = 0;
            $items = [];

            foreach ($lines as $itemId => $line) {
                $item = $order->items()->with('variant.material')->findOrFail($itemId);

                $this->match($item, $line['quantity'], $line['unit_price']);

                $vatRate = (float) $item->variant->material->vat_rate;
                $lineNet = round($line['quantity'] * $line['unit_price'], 2);

                $net += $lineNet;
                $vat += round($lineNet * $vatRate / 100, 2);

                $items[] = [
                    'purchase_order_item_id' => $item->id,
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'vat_rate' => $vatRate,
                ];
            }

            $net = round($net, 2);
            $vat = round($vat, 2);
            $gross = round($net + $vat, 2);

            $invoice = SupplierInvoice::create([
                'number' => $this->numbers->next('IV'),
                'vendor_invoice_number' => $vendorInvoiceNumber,
                'partner_id' => $order->partner_id,
                'purchase_order_id' => $order->id,
                'posting_date' => today(),
                'net_amount' => $net,
                'vat_amount' => $vat,
                'gross_amount' => $gross,
            ]);

            $invoice->items()->createMany($items);

            $journal = [['account' => '329.01', 'debit' => $net]];

            if ($vat > 0) {
                $journal[] = ['account' => '191', 'debit' => $vat];
            }

            $journal[] = ['account' => '320', 'credit' => $gross];

            $this->accounting->post("Satıcı faturası $vendorInvoiceNumber", $invoice, $journal);

            return $invoice;
        });
    }

    /** Üçlü eşleştirme: sipariş fiyatı + gelen miktar + fatura. */
    private function match($item, int $quantity, float $unitPrice): void
    {
        $open = $item->receivedQuantity() - $item->invoicedQuantity();

        if ($quantity <= 0 || $quantity > $open) {
            throw new DomainException("Fatura miktarı $quantity, faturalanabilir miktar $open.");
        }

        if (round($unitPrice * 100) !== round((float) $item->unit_price * 100)) {
            throw new DomainException("Fatura fiyatı $unitPrice, sipariş fiyatı {$item->unit_price}.");
        }
    }
}
