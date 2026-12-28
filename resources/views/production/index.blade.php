@extends('layout')

@section('title', 'Üretim emirleri')

@section('content')
    @can('create-production-order')
    <form method="POST" action="{{ route('production.store') }}" class="card">
        @csrf
        <div class="field">
            <label for="material_variant_id">Üretilecek malzeme</label>
            <select id="material_variant_id" name="material_variant_id" required>
                <option value="">Seç</option>
                @foreach ($variants as $variant)
                    <option value="{{ $variant->id }}" @selected(old('material_variant_id') == $variant->id)>{{ $variant->sku }} · {{ $variant->material->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="quantity">Miktar</label>
            <input type="number" id="quantity" name="quantity" value="{{ old('quantity') }}" min="1" max="100000" required>
        </div>
        <div class="field">
            <label for="unit_cost">Birim üretim maliyeti (₺)</label>
            <input type="number" id="unit_cost" name="unit_cost" value="{{ old('unit_cost') }}" min="0.01" step="0.01" required>
        </div>
        <div class="field">
            <label for="due_date">Termin</label>
            <input type="date" id="due_date" name="due_date" value="{{ old('due_date') }}" min="{{ today()->toDateString() }}" required>
        </div>
        <button type="submit" class="btn">Üretim emri aç</button>
    </form>
    @endcan

    <div class="card">
        <table>
            <thead>
                <tr><th>Emir</th><th>Malzeme</th><th>Termin</th><th>Durum</th><th>Stok belgesi</th><th class="num">Üretilen / İstenen</th></tr>
            </thead>
            <tbody>
                @forelse ($orders as $order)
                    <tr>
                        <td>{{ $order->number }}</td>
                        <td>{{ $order->variant->sku }} · {{ $order->variant->material->name }}</td>
                        <td>{{ $order->due_date->format('d.m.Y') }}</td>
                        <td><x-status :value="$order->status" /></td>
                        <td>{{ $order->document?->number ?? '-' }}</td>
                        <td class="num">{{ $order->completed_quantity ?? 0 }} / {{ $order->quantity }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">Henüz üretim emri yok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
