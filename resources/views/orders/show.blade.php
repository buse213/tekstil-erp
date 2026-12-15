@extends('layout')

@section('title', 'Sipariş ' . $order->number)

@section('action')
    <x-status :value="$order->status" />
@endsection

@section('content')
    <p class="muted">{{ $order->partner->name }} · {{ $order->order_date->format('d.m.Y') }}</p>

    <form method="POST" action="{{ route('orders.receive', $order) }}" class="card">
        @csrf
        <h2>Kalemler ve mal girişi</h2>
        <table>
            <thead>
                <tr>
                    <th>Malzeme</th><th class="num">Birim fiyat</th><th class="num">Sipariş</th>
                    <th class="num">Gelen</th><th class="num">Kalan</th><th>Şimdi gelen</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($order->items as $item)
                    @php($received = $item->receivedQuantity())
                    <tr>
                        <td>{{ $item->variant->sku }}<br><span class="muted">{{ $item->variant->material->name }}</span></td>
                        <td class="num">{{ number_format((float) $item->unit_price, 2, ',', '.') }} ₺</td>
                        <td class="num">{{ $item->quantity }}</td>
                        <td class="num">{{ $received }}</td>
                        <td class="num">{{ $item->quantity - $received }}</td>
                        <td>
                            @if ($item->quantity > $received)
                                <input type="number" name="quantities[{{ $item->id }}]" value="{{ old('quantities.' . $item->id) }}" min="0" aria-label="Şimdi gelen miktar">
                            @else
                                <span class="muted">Tamamı geldi</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if ($order->status !== 'completed')
            <div class="actions">
                <button type="submit" class="btn">Mal girişini kaydet</button>
            </div>
        @endif
    </form>

    <div class="card">
        <h2>Malzeme belgeleri</h2>
        <table>
            <thead>
                <tr><th>Belge</th><th>Hareket</th><th>Tarih</th><th class="num">Miktar</th><th>Muhasebe belgesi</th><th></th></tr>
            </thead>
            <tbody>
                @forelse ($documents as $document)
                    <tr>
                        <td>{{ $document->number }}</td>
                        <td><x-status :value="$document->movement_type" /></td>
                        <td>{{ $document->posting_date->format('d.m.Y') }}</td>
                        <td class="num">{{ sprintf('%+d', $document->items_sum_quantity) }}</td>
                        <td>{{ $document->journalEntry?->number ?? 'Yok' }}</td>
                        <td class="num">
                            @if (in_array($document->id, $reversedIds))
                                <span class="muted">İptal edildi</span>
                            @elseif ($document->movement_type === '101')
                                <form method="POST" action="{{ route('documents.reverse', $document) }}" onsubmit="return confirm('Bu mal girişi iptal edilsin mi?')">
                                    @csrf
                                    <button type="submit" class="btn btn-danger">İptal et</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">Henüz mal girişi yok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
