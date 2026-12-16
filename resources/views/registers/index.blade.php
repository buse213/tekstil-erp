@extends('layout')

@section('title', 'Mağaza kasaları')

@section('content')
    @can('operate-register')
    <form method="POST" action="{{ route('registers.store') }}" class="card">
        @csrf
        <h2>Kasa aç</h2>
        <div class="field">
            <label for="warehouse_id">Mağaza</label>
            <select id="warehouse_id" name="warehouse_id" required>
                @foreach ($stores as $store)
                    <option value="{{ $store->id }}" @selected(old('warehouse_id') == $store->id)>{{ $store->code }} {{ $store->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="opening_float">Çekmeceye konan bozuk para (₺)</label>
            <input id="opening_float" type="number" name="opening_float" value="{{ old('opening_float') }}" min="0" step="0.01" required>
        </div>
        <button type="submit" class="btn">Kasayı aç</button>
    </form>
    @endcan

    <div class="card">
        <table>
            <thead>
                <tr><th>Kasa</th><th>Mağaza</th><th>Açan</th><th>Tarih</th><th>Durum</th><th class="num">Fark</th></tr>
            </thead>
            <tbody>
                @forelse ($sessions as $session)
                    <tr>
                        <td><a href="{{ route('registers.show', $session) }}">{{ $session->number }}</a></td>
                        <td>{{ $session->warehouse->name }}</td>
                        <td>{{ $session->opener->name }}</td>
                        <td>{{ $session->created_at->format('d.m.Y') }}</td>
                        <td><x-status :value="$session->status" /></td>
                        <td class="num">{{ $session->status === 'closed' ? number_format($session->difference(), 2, ',', '.') . ' ₺' : '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">Henüz kasa açılmadı.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
