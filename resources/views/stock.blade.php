@extends('layout')

@section('title', 'Stok')

@section('content')
    <div class="card">
        <table>
            <thead>
                <tr><th>Malzeme</th>@foreach ($warehouses as $warehouse)<th class="num">{{ $warehouse->name }}</th>@endforeach<th class="num">Toplam</th>@can('view-accounting')<th class="num">Ort. maliyet</th><th class="num">Değer</th>@endcan</tr>
            </thead>
            <tbody>
                @foreach ($variants as $variant)
                    <tr>
                        <td>{{ $variant->sku }}<br><span class="muted">{{ $variant->material->name }} · {{ $variant->size }} · {{ $variant->color }}</span></td>
                        @foreach ($warehouses as $warehouse)
                        <td class="num">{{ $variant->stock($warehouse) }}</td>
                        @endforeach
                        <td class="num"><strong>{{ $variant->stock() }}</strong></td>
                        @can('view-accounting')
                        <td class="num">{{ number_format($variant->averageCost(), 2, ',', '.') }} ₺</td>
                        <td class="num">{{ number_format($variant->stockValue(), 2, ',', '.') }} ₺</td>
                        @endcan
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
