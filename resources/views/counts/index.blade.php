@extends('layout')

@section('title', 'Sayımlar')

@section('content')
    @can('count-stock')
    <form method="POST" action="{{ route('counts.store') }}" class="card">
        @csrf
        <div class="field">
            <label for="warehouse_id">Sayılacak depo</label>
            <select id="warehouse_id" name="warehouse_id" required>
                @foreach ($warehouses as $warehouse)
                    <option value="{{ $warehouse->id }}">{{ $warehouse->code }} {{ $warehouse->name }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn">Sayım aç</button>
    </form>
    @endcan

    <div class="card">
        <table>
            <thead>
                <tr><th>Sayım</th><th>Depo</th><th>Tarih</th><th>Durum</th></tr>
            </thead>
            <tbody>
                @forelse ($counts as $count)
                    <tr>
                        <td><a href="{{ route('counts.show', $count) }}">{{ $count->number }}</a></td>
                        <td>{{ $count->warehouse->name }}</td>
                        <td>{{ $count->created_at->format('d.m.Y') }}</td>
                        <td><x-status :value="$count->status" /></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="muted">Henüz sayım yok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
