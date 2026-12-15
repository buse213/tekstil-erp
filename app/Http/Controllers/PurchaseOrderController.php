<?php

namespace App\Http\Controllers;

use App\Models\MaterialDocument;
use App\Models\MaterialVariant;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Services\GoodsReceiptService;
use App\Services\PurchaseOrderService;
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
        $documents = MaterialDocument::with('journalEntry')
            ->withSum('items', 'quantity')
            ->where('purchase_order_id', $order->id)
            ->orderBy('id')
            ->get();

        return view('orders.show', [
            'order' => $order->load('partner', 'items.variant.material'),
            'documents' => $documents,
            'reversedIds' => $documents->pluck('reversed_document_id')->filter()->all(),
        ]);
    }

    public function receive(Request $request, PurchaseOrder $order, GoodsReceiptService $service): RedirectResponse
    {
        $data = $request->validate([
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'integer', 'min:0'],
        ], [], ['quantities.*' => 'miktar']);

        // Boş ve sıfır satırları at, kalanı sayıya çevir.
        $quantities = array_map('intval', array_filter($data['quantities']));

        try {
            $document = $service->post($order, $quantities);
        } catch (DomainException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return back()->with('success', "Mal girişi {$document->number} kaydedildi. Stok ve muhasebe güncellendi.");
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
