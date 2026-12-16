@extends('layout')

@section('title', 'İade: fiş ' . $sale->number)

@section('content')
    <p class="muted">{{ $sale->posting_date->format('d.m.Y') }} · {{ $sale->payment_method === 'cash' ? 'Nakit' : 'Kart' }} · Mal {{ $session->warehouse->name }} stoğuna girer, para aynı yoldan geri verilir. Önce müdür onayı gerekir.</p>

    <form method="POST" action="{{ route('registers.refund', ['session' => $session, 'sale' => $sale]) }}" class="card">
        @csrf
        <table>
            <thead>
                <tr><th>Malzeme</th><th class="num">Fiyat</th><th class="num">Satılan</th><th class="num">İade edilebilir</th><th>İade miktarı</th></tr>
            </thead>
            <tbody>
                @foreach ($sale->items as $item)
                    <tr>
                        <td>{{ $item->variant->sku }}<br><span class="muted">{{ $item->variant->material->name }} · {{ $item->variant->size }} · {{ $item->variant->color }}</span></td>
                        <td class="num">{{ number_format((float) $item->unit_price, 2, ',', '.') }} ₺</td>
                        <td class="num">{{ $item->quantity }}</td>
                        <td class="num">{{ $returnable[$item->material_variant_id] }}</td>
                        <td>
                            @if ($returnable[$item->material_variant_id] > 0)
                                <input type="number" name="quantities[{{ $item->material_variant_id }}]" value="{{ old('quantities.' . $item->material_variant_id) }}" min="0" max="{{ $returnable[$item->material_variant_id] }}" aria-label="{{ $item->variant->sku }} iade miktarı">
                            @else
                                <span class="muted">Tamamı iade edildi</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if (array_sum($returnable) > 0)
            <div class="field" style="margin: 16px 0 0">
                <label for="reason">İade sebebi</label>
                <input id="reason" name="reason" value="{{ old('reason') }}" maxlength="200" required>
            </div>
        @endif
        <div class="actions">
            @if (array_sum($returnable) > 0)
                <button type="submit" class="btn">Onaya gönder</button>
            @endif
            <a class="btn btn-light" href="{{ route('registers.show', $session) }}">Kasaya dön</a>
        </div>
    </form>
@endsection
