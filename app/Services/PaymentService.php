<?php

namespace App\Services;

use App\Models\CustomerInvoice;
use App\Models\Payment;
use App\Models\SupplierInvoice;
use DomainException;
use Illuminate\Support\Facades\DB;

class PaymentService
{
    public function __construct(
        private NumberRangeService $numbers,
        private AccountingService $accounting,
    ) {
    }

    /** Satıcıya ödeme (SAP: F-53): borç azalır, banka azalır. */
    public function paySupplier(SupplierInvoice $invoice, float $amount): Payment
    {
        return $this->post($invoice, $amount, 'Satıcıya ödeme', debit: '320', credit: '102');
    }

    /** Müşteriden tahsilat (SAP: F-28): banka artar, alacak azalır. */
    public function collectFromCustomer(CustomerInvoice $invoice, float $amount): Payment
    {
        return $this->post($invoice, $amount, 'Müşteriden tahsilat', debit: '102', credit: '120');
    }

    /** Ödeme veya tahsilat iptali: eksi tutarlı belge açar, faturanın borcu yeniden açılır. */
    public function reverse(Payment $payment): Payment
    {
        return DB::transaction(function () use ($payment) {
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);
            $payment->assertReversible();

            $reversal = Payment::create([
                'number' => $this->numbers->next('PY'),
                'invoice_type' => $payment->invoice_type,
                'invoice_id' => $payment->invoice_id,
                'partner_id' => $payment->partner_id,
                'posting_date' => today(),
                'amount' => -(float) $payment->amount,
                'reversed_id' => $payment->id,
            ]);

            $this->accounting->reverse($payment->journalEntry, $reversal);

            return $reversal;
        });
    }

    private function post(
        SupplierInvoice|CustomerInvoice $invoice,
        float $amount,
        string $description,
        string $debit,
        string $credit,
    ): Payment {
        return DB::transaction(function () use ($invoice, $amount, $description, $debit, $credit) {
            // Faturayı kilitle: aynı fatura aynı anda iki kez ödenmesin.
            $invoice = $invoice::lockForUpdate()->findOrFail($invoice->id);

            $amount = round($amount, 2);
            $open = $invoice->openAmount();

            if ($amount <= 0 || $amount > $open) {
                throw new DomainException("Geçersiz tutar: $amount ₺. Açık tutar: $open ₺.");
            }

            $payment = $invoice->payments()->create([
                'number' => $this->numbers->next('PY'),
                'partner_id' => $invoice->partner_id,
                'posting_date' => today(),
                'amount' => $amount,
            ]);

            $this->accounting->post("$description {$payment->number}", $payment, [
                ['account' => $debit, 'debit' => $amount],
                ['account' => $credit, 'credit' => $amount],
            ]);

            return $payment;
        });
    }
}
