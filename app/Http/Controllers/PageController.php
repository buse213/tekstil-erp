<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\MaterialDocument;
use App\Models\MaterialDocumentItem;
use App\Models\MaterialVariant;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\Warehouse;
use Illuminate\View\View;

class PageController extends Controller
{
    public function dashboard(): View
    {
        $balance = fn (string $code) => Account::where('code', $code)->first()?->balance() ?? 0;

        $sales = -$balance('600') - $balance('610'); // iadeler satıştan düşülür
        $cost = $balance('621');

        return view('dashboard', [
            'stockQuantity' => (int) MaterialDocumentItem::sum('quantity'),
            'stockValue' => $balance('153'),
            'uninvoiced' => -$balance('329.01'),
            'openOrders' => PurchaseOrder::where('status', '!=', 'completed')->count(),
            'openSales' => SalesOrder::where('status', '!=', 'completed')->count(),
            'sales' => $sales,
            'cost' => $cost,
            'profit' => $sales - $cost,
            'documents' => MaterialDocument::with('posSale')
                ->withSum('items', 'quantity')
                ->withSum(['items as moved_quantity' => fn ($query) => $query->where('quantity', '>', 0)], 'quantity')
                ->latest('id')
                ->take(8)
                ->get(),
        ]);
    }

    public function stock(): View
    {
        return view('stock', [
            'warehouses' => Warehouse::orderBy('id')->get(),
            'variants' => MaterialVariant::with('material')
                ->orderBy('sku')
                ->get(),
        ]);
    }

    public function accounting(): View
    {
        return view('accounting', [
            'accounts' => Account::withSum('lines', 'debit')->withSum('lines', 'credit')->orderBy('code')->get(),
            'entries' => JournalEntry::with('lines.account')->latest('id')->take(50)->get(),
        ]);
    }
}
