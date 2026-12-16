<?php

namespace App\Http\Controllers;

use App\Models\CustomerInvoice;
use App\Models\MaterialDocument;
use App\Models\MaterialVariant;
use App\Models\Partner;
use App\Models\SalesOrder;
use App\Models\Warehouse;
use App\Services\CustomerInvoiceService;
use App\Services\DeliveryService;
use App\Services\SalesOrderService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SalesOrderController extends Controller
{
    public function index(): View
    {
        return view('sales.index', [
            'orders' => SalesOrder::with('partner')->withSum('items', 'quantity')->latest('id')->get(),
        ]);
    }

    public function create(): View
    {
        return view('sales.create', [
            'customers' => Partner::where('is_customer', true)->where('is_active', true)->orderBy('name')->get(),
            'variants' => MaterialVariant::with('material')
                ->withSum('movements', 'quantity')
                ->where('is_active', true)
                ->orderBy('sku')
                ->get(),
        ]);
    }

    public function store(Request $request, SalesOrderService $service): RedirectResponse
    {
        $data = $request->validate([
            'partner_id' => ['required', 'exists:partners,id'],
            'items' => ['required', 'array'],
            'items.*.material_variant_id' => ['required', 'exists:material_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0.01'],
        ], [], [
            'partner_id' => 'müşteri',
            'items.*.material_variant_id' => 'malzeme',
            'items.*.quantity' => 'miktar',
            'items.*.unit_price' => 'birim fiyat',
        ]);

        try {
            $order = $service->create(Partner::findOrFail($data['partner_id']), array_values($data['items']));
        } catch (DomainException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return redirect()->route('sales.show', $order)->with('success', "Satış siparişi {$order->number} oluşturuldu.");
    }

    public function show(SalesOrder $order): View
    {
        $documents = MaterialDocument::with('journalEntry', 'items.warehouse')
            ->withSum('items', 'quantity')
            ->where('sales_order_id', $order->id)
            ->orderBy('id')
            ->get();

        $order->load('partner', 'items.variant.material');

        return view('sales.show', [
            'order' => $order,
            'documents' => $documents,
            'warehouses' => Warehouse::physical()->get(),
            'reversedIds' => $documents->pluck('reversed_document_id')->filter()->all(),
            'invoices' => CustomerInvoice::with('journalEntry', 'reversal')->where('sales_order_id', $order->id)->orderBy('id')->get(),
            'toInvoice' => $order->items->sum(fn ($item) => $item->deliveredQuantity() - $item->invoicedQuantity()),
        ]);
    }

    public function deliver(Request $request, SalesOrder $order, DeliveryService $service): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'integer', 'min:0'],
        ], [], ['warehouse_id' => 'depo', 'quantities.*' => 'miktar']);

        $quantities = array_map('intval', array_filter($data['quantities']));

        try {
            $document = $service->post($order, $quantities, Warehouse::findOrFail($data['warehouse_id']));
        } catch (DomainException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return back()->with('success', "Sevkiyat {$document->number} kaydedildi. Stok düştü, maliyet yazıldı.");
    }

    public function invoice(SalesOrder $order, CustomerInvoiceService $service): RedirectResponse
    {
        try {
            $invoice = $service->post($order);
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('success', "Fatura {$invoice->number} kesildi. Müşteriden alacak: {$invoice->gross_amount} ₺.");
    }

    public function reverseInvoice(CustomerInvoice $invoice, CustomerInvoiceService $service): RedirectResponse
    {
        try {
            $reversal = $service->reverse($invoice);
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('success', "Fatura {$invoice->number} iptal edildi. Ters kayıt: {$reversal->number}.");
    }

    public function reverse(MaterialDocument $document, DeliveryService $service): RedirectResponse
    {
        try {
            $reversal = $service->reverse($document);
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('success', "Sevkiyat {$document->number} iptal edildi. Ters kayıt: {$reversal->number}.");
    }
}
