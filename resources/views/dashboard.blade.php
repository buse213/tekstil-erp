@extends('layout')

@section('title', 'Panel')

@section('content')
    <div class="stats">
        <div class="card"><span>Stok adedi</span><strong>{{ number_format($stockQuantity, 0, ',', '.') }}</strong></div>
        @can('view-accounting')
        <div class="card"><span>Stok değeri (153)</span><strong>{{ number_format($stockValue, 2, ',', '.') }} ₺</strong></div>
        <div class="card"><span>Faturası beklenen (329.01)</span><strong>{{ number_format($uninvoiced, 2, ',', '.') }} ₺</strong></div>
        @endcan
        <div class="card"><span>Bekleyen satınalma</span><strong>{{ $openOrders }}</strong></div>
        @can('view-accounting')
        <div class="card"><span>Net satış (600 − 610)</span><strong>{{ number_format($sales, 2, ',', '.') }} ₺</strong></div>
        <div class="card"><span>Satılan malın maliyeti (621)</span><strong>{{ number_format($cost, 2, ',', '.') }} ₺</strong></div>
        <div class="card"><span>Brüt kâr</span><strong>{{ number_format($profit, 2, ',', '.') }} ₺</strong></div>
        @endcan
        <div class="card"><span>Bekleyen satış</span><strong>{{ $openSales }}</strong></div>
    </div>

    <div class="card">
        <h2>Son stok hareketleri</h2>
        <table>
            <thead>
                <tr><th>Belge</th><th>Hareket</th><th>Tarih</th><th class="num">Miktar</th></tr>
            </thead>
            <tbody>
                @forelse ($documents as $document)
                    <tr>
                        <td><a href="{{ match (true) {
                            $document->posSale !== null => auth()->user()->can('view-registers') ? route('registers.show', $document->posSale->cash_session_id) : route('stock'),
                            $document->stock_count_id !== null => route('counts.show', $document->stock_count_id),
                            $document->stock_transfer_id !== null => route('transfers.show', $document->stock_transfer_id),
                            $document->sales_order_id !== null => route('sales.show', $document->sales_order_id),
                            $document->production_order_id !== null => route('stock'),
                            default => route('orders.show', $document->purchase_order_id),
                        } }}">{{ $document->number }}</a></td>
                        <td><x-status :value="$document->movement_type" /></td>
                        <td>{{ $document->posting_date->format('d.m.Y') }}</td>
                        <td class="num">{{ $document->stock_transfer_id ? '⇄ ' . $document->moved_quantity : sprintf('%+d', $document->items_sum_quantity) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="muted">Henüz hareket yok. Önce bir sipariş açıp mal girişi yap.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
