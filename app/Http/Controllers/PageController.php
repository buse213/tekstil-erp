<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\MaterialDocument;
use App\Models\MaterialDocumentItem;
use App\Models\MaterialVariant;
use App\Models\PurchaseOrder;
use Illuminate\View\View;

class PageController extends Controller
{
    public function dashboard(): View
    {
        return view('dashboard', [
            'stockQuantity' => (int) MaterialDocumentItem::sum('quantity'),
            'stockValue' => Account::where('code', '153')->first()?->balance() ?? 0,
            'uninvoiced' => -(Account::where('code', '329.01')->first()?->balance() ?? 0),
            'openOrders' => PurchaseOrder::where('status', '!=', 'completed')->count(),
            'documents' => MaterialDocument::withSum('items', 'quantity')->latest('id')->take(8)->get(),
        ]);
    }

    public function stock(): View
    {
        return view('stock', [
            'variants' => MaterialVariant::with('material')
                ->withSum('movements', 'quantity')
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
