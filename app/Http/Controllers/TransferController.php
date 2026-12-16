<?php

namespace App\Http\Controllers;

use App\Models\MaterialVariant;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Services\TransferService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TransferController extends Controller
{
    public function index(): View
    {
        return view('transfers.index', [
            'transfers' => StockTransfer::with('from', 'to')->withSum('items', 'quantity')->latest('id')->get(),
        ]);
    }

    public function create(): View
    {
        return view('transfers.create', [
            'warehouses' => Warehouse::physical()->get(),
            'variants' => MaterialVariant::with('material')->where('is_active', true)->orderBy('sku')->get(),
        ]);
    }

    public function store(Request $request, TransferService $service): RedirectResponse
    {
        $data = $request->validate([
            'from_warehouse_id' => ['required', 'exists:warehouses,id'],
            'to_warehouse_id' => ['required', 'exists:warehouses,id'],
            'items' => ['required', 'array'],
            'items.*.material_variant_id' => ['required', 'exists:material_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ], [], [
            'from_warehouse_id' => 'gönderen depo',
            'to_warehouse_id' => 'alan depo',
            'items.*.material_variant_id' => 'malzeme',
            'items.*.quantity' => 'miktar',
        ]);

        try {
            $transfer = $service->ship(
                Warehouse::findOrFail($data['from_warehouse_id']),
                Warehouse::findOrFail($data['to_warehouse_id']),
                array_values($data['items']),
            );
        } catch (DomainException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return redirect()->route('transfers.show', $transfer)->with('success', "Transfer {$transfer->number} yola çıktı.");
    }

    public function show(StockTransfer $transfer): View
    {
        return view('transfers.show', [
            'transfer' => $transfer->load('from', 'to', 'items.variant.material', 'documents.items.warehouse', 'documents.items.variant'),
        ]);
    }

    public function receive(StockTransfer $transfer, TransferService $service): RedirectResponse
    {
        try {
            $service->receive($transfer);
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('success', "Transfer {$transfer->number} teslim alındı.");
    }

    public function cancel(StockTransfer $transfer, TransferService $service): RedirectResponse
    {
        try {
            $service->cancel($transfer);
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('success', "Transfer {$transfer->number} iptal edildi, mal geri döndü.");
    }
}
