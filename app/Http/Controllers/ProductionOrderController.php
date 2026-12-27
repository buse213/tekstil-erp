<?php

namespace App\Http\Controllers;

use App\Models\MaterialVariant;
use App\Models\ProductionOrder;
use App\Services\ProductionOrderService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class ProductionOrderController extends Controller
{
    public function index(): View
    {
        return view('production.index', [
            'orders' => ProductionOrder::with('variant.material', 'document')->latest('id')->get(),
            'variants' => MaterialVariant::with('material')->where('is_active', true)->orderBy('sku')->get(),
        ]);
    }

    public function store(Request $request, ProductionOrderService $service): RedirectResponse
    {
        $data = $request->validate([
            'material_variant_id' => ['required', 'exists:material_variants,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'unit_cost' => ['required', 'numeric', 'min:0.01'],
            'due_date' => ['required', 'date', 'after_or_equal:today'],
        ], [], [
            'material_variant_id' => 'malzeme',
            'quantity' => 'miktar',
            'unit_cost' => 'birim maliyet',
            'due_date' => 'termin',
        ]);

        try {
            $order = $service->create(
                MaterialVariant::findOrFail($data['material_variant_id']),
                (int) $data['quantity'],
                (float) $data['unit_cost'],
                Carbon::parse($data['due_date']),
            );
        } catch (DomainException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return redirect()->route('production.index')->with('success', "Üretim emri {$order->number} açıldı, fabrikaya iletilmeyi bekliyor.");
    }
}
