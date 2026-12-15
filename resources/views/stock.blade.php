@extends('layout')

@section('title', 'Stok')

@section('content')
    <div class="card">
        <table>
            <thead>
                <tr><th>SKU</th><th>Malzeme</th><th>Beden</th><th>Renk</th><th class="num">Stok</th>@can('view-accounting')<th class="num">Ort. maliyet</th><th class="num">Değer</th>@endcan</tr>
            </thead>
            <tbody>
                @foreach ($variants as $variant)
                    <tr>
                        <td>{{ $variant->sku }}</td>
                        <td>{{ $variant->material->name }}</td>
                        <td>{{ $variant->size }}</td>
                        <td>{{ $variant->color }}</td>
                        <td class="num">{{ (int) $variant->movements_sum_quantity }} {{ $variant->material->unit }}</td>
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
