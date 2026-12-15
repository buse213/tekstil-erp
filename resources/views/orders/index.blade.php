@extends('layout')

@section('title', 'Satınalma siparişleri')

@section('action')
    @can('create-purchase-order')
    <a class="btn" href="{{ route('orders.create') }}">Yeni sipariş</a>
    @endcan
@endsection

@section('content')
    <div class="card">
        <table>
            <thead>
                <tr><th>Sipariş</th><th>Satıcı</th><th>Tarih</th><th class="num">Miktar</th><th>Durum</th></tr>
            </thead>
            <tbody>
                @forelse ($orders as $order)
                    <tr>
                        <td><a href="{{ route('orders.show', $order) }}">{{ $order->number }}</a></td>
                        <td>{{ $order->partner->name }}</td>
                        <td>{{ $order->order_date->format('d.m.Y') }}</td>
                        <td class="num">{{ (int) $order->items_sum_quantity }}</td>
                        <td><x-status :value="$order->status" /></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted">Henüz sipariş yok. "Yeni sipariş" ile başla.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
