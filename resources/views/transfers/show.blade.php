@extends('layout')

@section('title', 'Transfer ' . $transfer->number)

@section('action')
    <x-status :value="$transfer->status" />
@endsection

@section('content')
    <p class="muted">{{ $transfer->from->name }} → {{ $transfer->to->name }} · {{ $transfer->created_at->format('d.m.Y') }}</p>

    <div class="card">
        <h2>Kalemler</h2>
        <table>
            <thead>
                <tr><th>SKU</th><th>Malzeme</th><th class="num">Miktar</th></tr>
            </thead>
            <tbody>
                @foreach ($transfer->items as $item)
                    <tr>
                        <td>{{ $item->variant->sku }}</td>
                        <td>{{ $item->variant->material->name }}</td>
                        <td class="num">{{ $item->quantity }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @can('transfer-stock')
        @if ($transfer->status === 'in_transit')
            <div class="actions">
                <form method="POST" action="{{ route('transfers.receive', $transfer) }}">
                    @csrf
                    <button type="submit" class="btn">Teslim al</button>
                </form>
                <form method="POST" action="{{ route('transfers.cancel', $transfer) }}" onsubmit="return confirm('Mal gönderen depoya geri dönsün mü?')">
                    @csrf
                    <button type="submit" class="btn btn-light">Transferi iptal et</button>
                </form>
            </div>
        @endif
        @endcan
    </div>

    <div class="card">
        <h2>Stok hareketleri</h2>
        <table>
            <thead>
                <tr><th>Belge</th><th>Hareket</th><th>SKU</th><th>Depo</th><th class="num">Miktar</th></tr>
            </thead>
            <tbody>
                @foreach ($transfer->documents as $document)
                    @foreach ($document->items as $item)
                        <tr>
                            <td>{{ $loop->first ? $document->number : '' }}</td>
                            <td>@if ($loop->first)<x-status :value="$document->movement_type" />@endif</td>
                            <td>{{ $item->variant->sku }}</td>
                            <td>{{ $item->warehouse->name }}</td>
                            <td class="num">{{ sprintf('%+d', $item->quantity) }}</td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
