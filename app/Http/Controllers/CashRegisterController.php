<?php

namespace App\Http\Controllers;

use App\Models\CashSession;
use App\Models\MaterialVariant;
use App\Models\PosSale;
use App\Models\Warehouse;
use App\Services\CashRegisterService;
use App\Services\RefundRequestService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CashRegisterController extends Controller
{
    public function index(): View
    {
        return view('registers.index', [
            'sessions' => CashSession::with('warehouse', 'opener')->latest('id')->get(),
            'stores' => Warehouse::where('type', 'store')->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request, CashRegisterService $service): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'opening_float' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
        ], [], ['warehouse_id' => 'mağaza', 'opening_float' => 'açılış parası']);

        try {
            $session = $service->open(
                Warehouse::findOrFail($data['warehouse_id']),
                $request->user(),
                (float) $data['opening_float'],
            );
        } catch (DomainException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return redirect()->route('registers.show', $session)->with('success', "Kasa {$session->number} açıldı.");
    }

    public function show(CashSession $session): View
    {
        $session->load('warehouse', 'opener', 'closer', 'sales.items.variant');

        // Yalnızca bu mağazada stoğu olan ürünler satılabilir.
        $products = MaterialVariant::with('material')->where('is_active', true)->orderBy('sku')->get()
            ->map(fn ($variant) => ['variant' => $variant, 'stock' => $variant->stock($session->warehouse)])
            ->filter(fn ($product) => $product['stock'] > 0);

        return view('registers.show', ['session' => $session, 'products' => $products]);
    }

    public function sell(Request $request, CashSession $session, CashRegisterService $service): RedirectResponse
    {
        $data = $request->validate([
            'payment_method' => ['required', 'in:cash,card'],
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'integer', 'min:0'],
        ], [], ['payment_method' => 'ödeme türü', 'quantities.*' => 'miktar']);

        $lines = [];

        foreach (array_filter($data['quantities']) as $variantId => $quantity) {
            $lines[] = ['material_variant_id' => $variantId, 'quantity' => (int) $quantity];
        }

        try {
            $sale = $service->sell($session, $lines, $data['payment_method']);
        } catch (DomainException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return back()->with('success', "Fiş {$sale->number}: {$sale->gross_amount} ₺.");
    }

    /** Fiş numarasıyla iade ekranı. Fiş başka günden veya başka mağazadan olabilir. */
    public function refundForm(Request $request, CashSession $session): View|RedirectResponse
    {
        $data = $request->validate(['number' => ['required', 'string', 'max:20']], [], ['number' => 'fiş numarası']);
        $sale = PosSale::with('items.variant.material')->where('number', $data['number'])->whereNull('original_sale_id')->first();

        if ($session->status !== 'open' || $sale === null) {
            return redirect()->route('registers.show', $session)->withErrors($sale ? 'Bu kasa kapanmış.' : 'Bu numarada satış fişi yok.');
        }

        return view('refund', ['session' => $session, 'sale' => $sale, 'returnable' => $sale->returnableQuantities()]);
    }

    /** Kasiyer iadeyi yapmaz, ister. Onayı RefundRequestController alır. */
    public function refund(Request $request, CashSession $session, PosSale $sale, RefundRequestService $service): RedirectResponse
    {
        $data = $request->validate([
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'max:200'],
        ], [], ['quantities.*' => 'miktar', 'reason' => 'iade sebebi']);

        try {
            $refund = $service->request(
                $session,
                $sale,
                array_map('intval', array_filter($data['quantities'])),
                $data['reason'],
                $request->user(),
            );
        } catch (DomainException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return redirect()->route('refund-requests.index')
            ->with('success', "İade isteği {$refund->number} gönderildi. Onaylanmadan müşteriye para verme.");
    }

    public function close(Request $request, CashSession $session, CashRegisterService $service): RedirectResponse
    {
        $data = $request->validate(
            ['counted_cash' => ['required', 'numeric', 'min:0', 'decimal:0,2']],
            [],
            ['counted_cash' => 'sayılan para'],
        );

        try {
            $service->close($session, $request->user(), (float) $data['counted_cash']);
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('success', 'Kasa kapandı, para bankaya aktarıldı.');
    }
}
