@extends('layout')

@section('title', 'Mağaza ikmali')

@section('content')
    <div class="card">
        <p class="muted" style="margin-top: 0">Tahmin, son 4 haftanın ağırlıklı ortalamasıdır: yeni haftalar daha önemlidir. Hedef 2 haftalık maldır.</p>
        <table>
            <thead>
                <tr>
                    <th>Mağaza</th><th>Malzeme</th><th class="num">Son 4 hafta</th><th class="num">Tahmin</th>
                    <th class="num">Hedef</th><th class="num">Stok</th><th class="num">Yolda</th><th class="num">Öneri</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <td>{{ $row['store']->name }}</td>
                        <td>{{ $row['variant']->sku }}</td>
                        <td class="num">{{ implode(' · ', array_reverse($row['weeks'])) }}</td>
                        <td class="num">{{ number_format($row['forecast'], 1, ',', '.') }}</td>
                        <td class="num">{{ $row['target'] }}</td>
                        <td class="num">{{ $row['stock'] }}</td>
                        <td class="num">{{ $row['in_transit'] }}</td>
                        <td class="num">
                            <strong>{{ $row['suggested'] }}</strong>
                            @if ($row['suggested'] < $row['need'])
                                <br><span class="muted">gereken {{ $row['need'] }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="muted">Son 4 haftada mağaza satışı yok, tahmin yapılamıyor.</td></tr>
                @endforelse
            </tbody>
        </table>

        @if ($rows->sum('suggested') > 0)
            <form method="POST" action="{{ route('replenishment.store') }}" class="actions">
                @csrf
                <button type="submit" class="btn">Transferleri oluştur</button>
            </form>
        @endif
    </div>
@endsection
