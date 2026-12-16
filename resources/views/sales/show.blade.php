@extends('layout')

@section('title', 'Satış siparişi ' . $order->number)

@section('action')
    <x-status :value="$order->status" />
@endsection

@section('content')
    <p class="muted">{{ $order->partner->name }} · {{ $order->order_date->format('d.m.Y') }}</p>

    <form method="POST" action="{{ route('sales.deliver', $order) }}" class="card">
        @csrf
        <h2>Kalemler ve sevkiyat</h2>
        @can('deliver-goods')
        @if ($order->status !== 'completed')
            <div class="field">
                <label for="warehouse_id">Malın çıkacağı depo</label>
                <select id="warehouse_id" name="warehouse_id" required>
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" @selected(old('warehouse_id') == $warehouse->id)>{{ $warehouse->code }} {{ $warehouse->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        @endcan
        <table>
            <thead>
                <tr>
                    <th>Malzeme</th><th class="num">Fiyat</th><th class="num">Sipariş</th><th class="num">Sevk edilen</th>
                    <th class="num">Kalan</th><th>Depolarda</th>@can('deliver-goods')<th>Şimdi sevk et</th>@endcan
                </tr>
            </thead>
            <tbody>
                @foreach ($order->items as $item)
                    @php($delivered = $item->deliveredQuantity())
                    <tr>
                        <td>{{ $item->variant->sku }}<br><span class="muted">{{ $item->variant->material->name }}</span></td>
                        <td class="num">{{ number_format((float) $item->unit_price, 2, ',', '.') }} ₺</td>
                        <td class="num">{{ $item->quantity }}</td>
                        <td class="num">{{ $delivered }}</td>
                        <td class="num">{{ $item->quantity - $delivered }}</td>
                        <td>@foreach ($warehouses as $warehouse)<div>{{ $warehouse->code }}: {{ $item->variant->stock($warehouse) }}</div>@endforeach</td>
                        @can('deliver-goods')
                        <td>
                            @if ($item->quantity > $delivered)
                                <input type="number" name="quantities[{{ $item->id }}]" value="{{ old('quantities.' . $item->id) }}" min="0" aria-label="Sevk miktarı">
                            @else
                                <span class="muted">Tamamı sevk edildi</span>
                            @endif
                        </td>
                        @endcan
                    </tr>
                @endforeach
            </tbody>
        </table>

        @can('deliver-goods')
        @if ($order->status !== 'completed')
            <div class="actions">
                <button type="submit" class="btn">Sevkiyatı kaydet</button>
            </div>
        @endif
        @endcan
    </form>

    <div class="card">
        <h2>Sevkiyat belgeleri</h2>
        <table>
            <thead>
                <tr><th>Belge</th><th>Hareket</th><th>Depo</th><th>Tarih</th><th class="num">Miktar</th><th>Muhasebe belgesi</th><th></th></tr>
            </thead>
            <tbody>
                @forelse ($documents as $document)
                    <tr>
                        <td>{{ $document->number }}</td>
                        <td><x-status :value="$document->movement_type" /></td>
                        <td>{{ $document->items->first()?->warehouse->name }}</td>
                        <td>{{ $document->posting_date->format('d.m.Y') }}</td>
                        <td class="num">{{ sprintf('%+d', $document->items_sum_quantity) }}</td>
                        <td>{{ $document->journalEntry?->number ?? 'Yok' }}</td>
                        <td class="num">
                            @if (in_array($document->id, $reversedIds))
                                <span class="muted">İptal edildi</span>
                            @elseif ($document->movement_type === '601' && auth()->user()->can('deliver-goods'))
                                <form method="POST" action="{{ route('deliveries.reverse', $document) }}" onsubmit="return confirm('Bu sevkiyat iptal edilsin mi?')">
                                    @csrf
                                    <button type="submit" class="btn btn-danger">İptal et</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="muted">Henüz sevkiyat yok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card">
        <h2>Müşteri faturaları</h2>
        <table>
            <thead>
                <tr><th>Fatura</th><th>Tarih</th><th class="num">Net</th><th class="num">KDV</th><th class="num">Toplam</th><th>Muhasebe belgesi</th><th></th></tr>
            </thead>
            <tbody>
                @forelse ($invoices as $invoice)
                    <tr>
                        <td>{{ $invoice->number }}</td>
                        <td>{{ $invoice->posting_date->format('d.m.Y') }}</td>
                        <td class="num">{{ number_format((float) $invoice->net_amount, 2, ',', '.') }} ₺</td>
                        <td class="num">{{ number_format((float) $invoice->vat_amount, 2, ',', '.') }} ₺</td>
                        <td class="num">{{ number_format((float) $invoice->gross_amount, 2, ',', '.') }} ₺</td>
                        <td>{{ $invoice->journalEntry?->number ?? 'Yok' }}</td>
                        <td class="num">
                            @if ($invoice->isReversal())
                                <span class="muted">İptal belgesi</span>
                            @elseif ($invoice->isReversed())
                                <span class="muted">İptal edildi</span>
                            @elseif (auth()->user()->can('issue-customer-invoice'))
                                <form method="POST" action="{{ route('customer-invoices.reverse', $invoice) }}" onsubmit="return confirm('Bu fatura iptal edilsin mi?')">
                                    @csrf
                                    <button type="submit" class="btn btn-danger">İptal et</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="muted">Henüz fatura yok.</td></tr>
                @endforelse
            </tbody>
        </table>

        @if ($toInvoice > 0 && auth()->user()->can('issue-customer-invoice'))
            <form method="POST" action="{{ route('sales.invoice', $order) }}" class="actions">
                @csrf
                <button type="submit" class="btn">Sevk edilen {{ $toInvoice }} adedi faturala</button>
            </form>
        @endif
    </div>
@endsection
