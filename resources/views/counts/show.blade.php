@extends('layout')

@section('title', 'Sayım ' . $count->number)

@section('action')
    <x-status :value="$count->status" />
@endsection

@section('content')
    <p class="muted">{{ $count->warehouse->name }} · {{ $count->created_at->format('d.m.Y') }}</p>

    @if ($count->status === 'open')
        @can('count-stock')
        <form method="POST" action="{{ route('counts.enter', $count) }}" class="card">
            @csrf
            <h2>Rafta saydığın miktarlar</h2>
            <p class="muted">Sistemdeki miktar bilerek gösterilmiyor: gördüğün sayıyı yazma, raftakini say. Yoksa 0 yaz.</p>
            <table>
                <thead>
                    <tr><th>Malzeme</th><th>Sayılan</th></tr>
                </thead>
                <tbody>
                    @foreach ($count->items as $item)
                        <tr>
                            <td>{{ $item->variant->sku }}<br><span class="muted">{{ $item->variant->material->name }} · {{ $item->variant->size }} · {{ $item->variant->color }}</span></td>
                            <td><input type="number" name="quantities[{{ $item->id }}]" value="{{ old('quantities.' . $item->id) }}" min="0" aria-label="{{ $item->variant->sku }} sayılan miktar" required></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="actions">
                <button type="submit" class="btn">Sayımı kaydet</button>
            </div>
        </form>
        @else
        <div class="card">Sayım sürüyor. Depocu miktarları girince farklar burada görünecek.</div>
        @endcan
    @elseif ($count->status === 'counted' && ! auth()->user()->can('post-stock-count'))
        <div class="card">Sayım kaydedildi, muhasebe onayı bekliyor.</div>
    @elseif ($count->status !== 'cancelled')
        <div class="card">
            <h2>Farklar</h2>
            <table>
                <thead>
                    <tr><th>Malzeme</th><th class="num">Sistemde</th><th class="num">Sayılan</th><th class="num">Fark</th>@can('view-accounting')<th class="num">Fark tutarı</th>@endcan</tr>
                </thead>
                <tbody>
                    @foreach ($count->items as $item)
                        <tr>
                            <td>{{ $item->variant->sku }}</td>
                            <td class="num">{{ $item->book_quantity }}</td>
                            <td class="num">{{ $item->counted_quantity }}</td>
                            <td class="num">@if ($item->difference() !== 0)<strong>{{ sprintf('%+d', $item->difference()) }}</strong>@else 0 @endif</td>
                            @can('view-accounting')
                            <td class="num">{{ number_format($item->difference() * $item->cost(), 2, ',', '.') }} ₺</td>
                            @endcan
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @can('post-stock-count')
    @if (in_array($count->status, ['open', 'counted']))
        <div class="card">
            <div class="actions" style="margin-top: 0">
                @if ($count->status === 'counted')
                    <form method="POST" action="{{ route('counts.post', $count) }}">
                        @csrf
                        <button type="submit" class="btn">Farkları işle</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('counts.cancel', $count) }}" onsubmit="return confirm('Sayım iptal edilsin mi?')">
                    @csrf
                    <button type="submit" class="btn btn-light">Sayımı iptal et</button>
                </form>
            </div>
        </div>
    @endif
    @endcan

    @if ($count->status === 'posted')
        <div class="card">
            <h2>Oluşan belgeler</h2>
            <table>
                <thead>
                    <tr><th>Belge</th><th>Hareket</th><th>Muhasebe belgesi</th></tr>
                </thead>
                <tbody>
                    @forelse ($count->documents as $document)
                        <tr>
                            <td>{{ $document->number }}</td>
                            <td><x-status :value="$document->movement_type" /></td>
                            <td>{{ $document->journalEntry?->number ?? 'Yok' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="muted">Fark çıkmadı, belge oluşmadı.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
@endsection
