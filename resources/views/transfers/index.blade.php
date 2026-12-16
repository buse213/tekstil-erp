@extends('layout')

@section('title', 'Depo transferleri')

@section('action')
    @can('transfer-stock')
    <a class="btn" href="{{ route('transfers.create') }}">Yeni transfer</a>
    @endcan
@endsection

@section('content')
    <div class="card">
        <table>
            <thead>
                <tr><th>Transfer</th><th>Nereden</th><th>Nereye</th><th>Tarih</th><th class="num">Miktar</th><th>Durum</th></tr>
            </thead>
            <tbody>
                @forelse ($transfers as $transfer)
                    <tr>
                        <td><a href="{{ route('transfers.show', $transfer) }}">{{ $transfer->number }}</a></td>
                        <td>{{ $transfer->from->name }}</td>
                        <td>{{ $transfer->to->name }}</td>
                        <td>{{ $transfer->created_at->format('d.m.Y') }}</td>
                        <td class="num">{{ (int) $transfer->items_sum_quantity }}</td>
                        <td><x-status :value="$transfer->status" /></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">Henüz transfer yok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
