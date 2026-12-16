<?php

namespace App\Http\Controllers;

use App\Models\MaterialDocument;
use App\Models\MaterialVariant;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\SupplierInvoice;
use App\Models\Warehouse;
use App\Services\GoodsReceiptService;
use App\Services\PurchaseOrderService;
use App\Services\SupplierInvoiceService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

// Controller sadece istek alır ve servisi çağırır. İş kuralları servislerde.
class PurchaseOrderController extends Controller
{
    public function index(): View
    {
        return view('orders.index', [
            'orders' => PurchaseOrder::with('partner')->withSum('items', 'quantity')->latest('id')->get(),
        ]);
    }

    public function create(): View
    {
        return view('orders.create', [
            'vendors' => Partner::where('is_vendor', true)->where('is_active', true)->orderBy('name')->get(),
            'variants' => MaterialVariant::with('material')->where('is_active', true)->orderBy('sku')->get(),
        ]);
    }

    public function store(Request $request, PurchaseOrderService $service): RedirectResponse
    {
        $data = $request->validate([
            'partner_id' => ['required', 'exists:partners,id'],
            'items' => ['required', 'array'],
            'items.*.material_variant_id' => ['required', 'exists:material_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ], [], [
            'partner_id' => 'satıcı',
            'items.*.material_variant_id' => 'malzeme',
            'items.*.quantity' => 'miktar',
            'items.*.unit_price' => 'birim fiyat',
        ]);

        try {
            $order = $service->create(Partner::findOrFail($data['partner_id']), array_values($data['items']));
        } catch (DomainException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return redirect()->route('orders.show', $order)->with('success', "Sipariş {$order->number} oluşturuldu.");
    }

    public function show(PurchaseOrder $order): View
    {
        $documents = MaterialDocument::with('journalEntry', 'items.warehouse')
            ->withSum('items', 'quantity')
            ->where('purchase_order_id', $order->id)
            ->orderBy('id')
            ->get();

        return view('orders.show', [
            'order' => $order->load('partner', 'items.variant.material'),
            'documents' => $documents,
            'warehouses' => Warehouse::physical()->get(),
            'reversedIds' => $documents->pluck('reversed_document_id')->filter()->all(),
            'invoices' => SupplierInvoice::with('journalEntry', 'reversal')->where('purchase_order_id', $order->id)->orderBy('id')->get(),
        ]);
    }

    public function receive(Request $request, PurchaseOrder $order, GoodsReceiptService $service): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'integer', 'min:0'],
        ], [], ['warehouse_id' => 'depo', 'quantities.*' => 'miktar']);

        // Boş ve sıfır satırları at, kalanı sayıya çevir.
        $quantities = array_map('intval', array_filter($data['quantities']));

        try {
            $document = $service->post($order, $quantities, Warehouse::findOrFail($data['warehouse_id']));
        } catch (DomainException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return back()->with('success', "Mal girişi {$document->number} kaydedildi. Stok ve muhasebe güncellendi.");
    }

    public function invoice(Request $request, PurchaseOrder $order, SupplierInvoiceService $service): RedirectResponse
    {
        $data = $request->validate([
            'vendor_invoice_number' => ['required', 'string', 'max:30'],
            'lines' => ['required', 'array'],
            'lines.*.quantity' => ['nullable', 'integer', 'min:0'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0'],
        ], [], [
            'vendor_invoice_number' => 'fatura numarası',
            'lines.*.quantity' => 'fatura miktarı',
            'lines.*.unit_price' => 'fatura fiyatı',
        ]);

        $lines = array_filter($data['lines'], fn ($line) => (int) ($line['quantity'] ?? 0) > 0);

        try {
            $invoice = $service->post($order, $data['vendor_invoice_number'], $lines);
        } catch (DomainException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return back()->with('success', "Fatura {$invoice->number} kaydedildi. Satıcıya borç: {$invoice->gross_amount} ₺.");
    }

    public function reverseInvoice(SupplierInvoice $invoice, SupplierInvoiceService $service): RedirectResponse
    {
        try {
            $reversal = $service->reverse($invoice);
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('success', "Fatura {$invoice->number} iptal edildi. Ters kayıt: {$reversal->number}.");
    }

    public function reverse(MaterialDocument $document, GoodsReceiptService $service): RedirectResponse
    {
        try {
            $reversal = $service->reverse($document);
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('success', "Belge {$document->number} iptal edildi. Ters kayıt: {$reversal->number}.");
    }
}
