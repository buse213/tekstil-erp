@extends('layout')

@section('title', 'İade istekleri')

@section('content')
    <div class="card">
        <table>
            <thead>
                <tr><th>İstek</th><th>Mağaza</th><th>Ürün</th><th>Sebep</th><th class="num">Tutar</th><th>İsteyen</th><th>Durum</th><th></th></tr>
            </thead>
            <tbody>
                @forelse ($requests as $refund)
                    <tr>
                        <td>{{ $refund->number }}<br><span class="muted">Fiş {{ $refund->sale->number }}</span></td>
                        <td>{{ $refund->session->warehouse->name }}</td>
                        <td>@foreach ($refund->sale->items as $item)@if ($refund->quantities[$item->material_variant_id] ?? 0)<div>{{ $refund->quantities[$item->material_variant_id] }} × {{ $item->variant->sku }}</div>@endif @endforeach</td>
                        <td>{{ $refund->reason }}</td>
                        <td class="num">{{ number_format($refund->amount(), 2, ',', '.') }} ₺<br><span class="muted">{{ $refund->sale->payment_method === 'cash' ? 'Nakit' : 'Kart' }}</span></td>
                        <td>{{ $refund->requester->name }}</td>
                        <td><x-status :value="$refund->status" />@if ($refund->decider)<br><span class="muted">{{ $refund->decider->name }}</span>@endif</td>
                        <td>
                            @if ($refund->status === 'pending')
                                @if ($refund->requested_by === auth()->id())
                                    <span class="muted">Başkası onaylamalı</span>
                                @else
                                    @can('approve-refund')
                                    <div class="inline">
                                        <form method="POST" action="{{ route('refund-requests.approve', $refund) }}">
                                            @csrf
                                            <button type="submit" class="btn">Onayla</button>
                                        </form>
                                        <form method="POST" action="{{ route('refund-requests.reject', $refund) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-danger">Reddet</button>
                                        </form>
                                    </div>
                                    @endcan
                                @endif
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="muted">Henüz iade isteği yok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
