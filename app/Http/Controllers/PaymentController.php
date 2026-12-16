<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\CustomerInvoice;
use App\Models\Payment;
use App\Models\SupplierInvoice;
use App\Services\PaymentService;
use Closure;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function index(): View
    {
        $isOpen = fn ($invoice) => $invoice->openAmount() > 0;

        return view('payments', [
            'bank' => Account::where('code', '102')->first()?->balance() ?? 0,
            'supplierInvoices' => SupplierInvoice::with('partner')->orderBy('id')->get()->filter($isOpen),
            'customerInvoices' => CustomerInvoice::with('partner')->orderBy('id')->get()->filter($isOpen),
            'payments' => Payment::with('partner', 'invoice', 'journalEntry', 'reversal')->latest('id')->take(20)->get(),
        ]);
    }

    public function paySupplier(Request $request, SupplierInvoice $invoice, PaymentService $service): RedirectResponse
    {
        return $this->record($request, fn (float $amount) => $service->paySupplier($invoice, $amount));
    }

    public function collectFromCustomer(Request $request, CustomerInvoice $invoice, PaymentService $service): RedirectResponse
    {
        return $this->record($request, fn (float $amount) => $service->collectFromCustomer($invoice, $amount));
    }

    public function reverse(Payment $payment, PaymentService $service): RedirectResponse
    {
        try {
            $reversal = $service->reverse($payment);
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('success', "{$payment->number} iptal edildi. Ters kayıt: {$reversal->number}.");
    }

    private function record(Request $request, Closure $action): RedirectResponse
    {
        $data = $request->validate(
            ['amount' => ['required', 'numeric', 'min:0.01', 'decimal:0,2']],
            [],
            ['amount' => 'tutar'],
        );

        try {
            $payment = $action((float) $data['amount']);
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('success', "Belge {$payment->number} kaydedildi: {$payment->amount} ₺.");
    }
}
