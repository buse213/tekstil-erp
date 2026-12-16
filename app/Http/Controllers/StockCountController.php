<?php

namespace App\Http\Controllers;

use App\Models\StockCount;
use App\Models\Warehouse;
use App\Services\StockCountService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockCountController extends Controller
{
    public function index(): View
    {
        return view('counts.index', [
            'counts' => StockCount::with('warehouse')->latest('id')->get(),
            'warehouses' => Warehouse::physical()->get(),
        ]);
    }

    public function store(Request $request, StockCountService $service): RedirectResponse
    {
        $data = $request->validate(['warehouse_id' => ['required', 'exists:warehouses,id']], [], ['warehouse_id' => 'depo']);

        try {
            $count = $service->open(Warehouse::findOrFail($data['warehouse_id']));
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return redirect()->route('counts.show', $count)->with('success', "Sayım {$count->number} açıldı.");
    }

    public function show(StockCount $count): View
    {
        return view('counts.show', [
            'count' => $count->load('warehouse', 'items.variant.material', 'documents.journalEntry'),
        ]);
    }

    public function enter(Request $request, StockCount $count, StockCountService $service): RedirectResponse
    {
        $data = $request->validate([
            'quantities' => ['required', 'array'],
            'quantities.*' => ['required', 'integer', 'min:0'],
        ], [], ['quantities.*' => 'sayılan miktar']);

        try {
            $service->enter($count, array_map('intval', $data['quantities']));
        } catch (DomainException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return back()->with('success', 'Sayım kaydedildi, muhasebe onayı bekliyor.');
    }

    public function post(StockCount $count, StockCountService $service): RedirectResponse
    {
        try {
            $service->post($count);
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('success', 'Sayım farkları stoğa ve muhasebeye işlendi.');
    }

    public function cancel(StockCount $count, StockCountService $service): RedirectResponse
    {
        try {
            $service->cancel($count);
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('success', 'Sayım iptal edildi, stok değişmedi.');
    }
}
