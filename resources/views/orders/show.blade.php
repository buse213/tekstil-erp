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
        @can('receive-goods')
        @if ($order->status !== 'completed')
            <div class="field">
                <label for="warehouse_id">Malın gireceği depo</label>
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
                    <th>Malzeme</th><th class="num">Birim fiyat</th><th class="num">Sipariş</th>
                    <th class="num">Gelen</th><th class="num">Kalan</th>@can('receive-goods')<th>Şimdi gelen</th>@endcan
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
                        @can('receive-goods')
                        <td>
                            @if ($item->quantity > $received)
                                <input type="number" name="quantities[{{ $item->id }}]" value="{{ old('quantities.' . $item->id) }}" min="0" aria-label="Şimdi gelen miktar">
                            @else
                                <span class="muted">Tamamı geldi</span>
                            @endif
                        </td>
                        @endcan
                    </tr>
                @endforeach
            </tbody>
        </table>

        @can('receive-goods')
        @if ($order->status !== 'completed')
            <div class="actions">
                <button type="submit" class="btn">Mal girişini kaydet</button>
            </div>
        @endif
        @endcan
    </form>

    <div class="card">
        <h2>Malzeme belgeleri</h2>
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
                            @elseif ($document->movement_type === '101' && auth()->user()->can('receive-goods'))
                                <form method="POST" action="{{ route('documents.reverse', $document) }}" onsubmit="return confirm('Bu mal girişi iptal edilsin mi?')">
                                    @csrf
                                    <button type="submit" class="btn btn-danger">İptal et</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="muted">Henüz mal girişi yok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @can('enter-supplier-invoice')
    <form method="POST" action="{{ route('orders.invoice', $order) }}" class="card">
        @csrf
        <h2>Satıcı faturası gir</h2>
        <div class="field">
            <label for="vendor_invoice_number">Satıcının fatura numarası</label>
            <input id="vendor_invoice_number" name="vendor_invoice_number" value="{{ old('vendor_invoice_number') }}" maxlength="30" required>
        </div>
        <table>
            <thead>
                <tr><th>Malzeme</th><th class="num">Gelen</th><th class="num">Faturalanan</th><th>Fatura miktarı</th><th>Fatura fiyatı (₺)</th></tr>
            </thead>
            <tbody>
                @foreach ($order->items as $item)
                    @php($open = $item->receivedQuantity() - $item->invoicedQuantity())
                    <tr>
                        <td>{{ $item->variant->sku }}</td>
                        <td class="num">{{ $item->receivedQuantity() }}</td>
                        <td class="num">{{ $item->invoicedQuantity() }}</td>
                        <td><input type="number" name="lines[{{ $item->id }}][quantity]" value="{{ old('lines.' . $item->id . '.quantity', $open) }}" min="0" aria-label="Fatura miktarı"></td>
                        <td><input type="number" name="lines[{{ $item->id }}][unit_price]" value="{{ old('lines.' . $item->id . '.unit_price', $item->unit_price) }}" min="0" step="0.01" aria-label="Fatura fiyatı" required></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="actions">
            <button type="submit" class="btn">Faturayı kaydet</button>
        </div>
    </form>
    @endcan

    <div class="card">
        <h2>Faturalar</h2>
        <table>
            <thead>
                <tr><th>Belge</th><th>Satıcı fatura no</th><th class="num">Net</th><th class="num">KDV</th><th class="num">Toplam</th><th>Muhasebe belgesi</th><th></th></tr>
            </thead>
            <tbody>
                @forelse ($invoices as $invoice)
                    <tr>
                        <td>{{ $invoice->number }}</td>
                        <td>{{ $invoice->vendor_invoice_number }}</td>
                        <td class="num">{{ number_format((float) $invoice->net_amount, 2, ',', '.') }} ₺</td>
                        <td class="num">{{ number_format((float) $invoice->vat_amount, 2, ',', '.') }} ₺</td>
                        <td class="num">{{ number_format((float) $invoice->gross_amount, 2, ',', '.') }} ₺</td>
                        <td>{{ $invoice->journalEntry?->number ?? 'Yok' }}</td>
                        <td class="num">
                            @if ($invoice->isReversal())
                                <span class="muted">İptal belgesi</span>
                            @elseif ($invoice->isReversed())
                                <span class="muted">İptal edildi</span>
                            @elseif (auth()->user()->can('enter-supplier-invoice'))
                                <form method="POST" action="{{ route('supplier-invoices.reverse', $invoice) }}" onsubmit="return confirm('Bu fatura iptal edilsin mi?')">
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
    </div>
@endsection
