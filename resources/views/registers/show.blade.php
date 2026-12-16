@extends('layout')

@section('title', 'Kasa ' . $session->number)

@section('action')
    <x-status :value="$session->status" />
@endsection

@section('content')
    <p class="muted">{{ $session->warehouse->name }} · {{ $session->created_at->format('d.m.Y') }} · Açan: {{ $session->opener->name }}</p>

    @if ($session->status === 'closed')
        <div class="stats">
            <div class="card"><span>Olması gereken nakit</span><strong>{{ number_format((float) $session->expected_cash, 2, ',', '.') }} ₺</strong></div>
            <div class="card"><span>Sayılan nakit</span><strong>{{ number_format((float) $session->counted_cash, 2, ',', '.') }} ₺</strong></div>
            <div class="card"><span>Fark</span><strong>{{ number_format($session->difference(), 2, ',', '.') }} ₺</strong></div>
            <div class="card"><span>Kartlı satış</span><strong>{{ number_format($session->salesTotal('card'), 2, ',', '.') }} ₺</strong></div>
        </div>
    @else
        @can('operate-register')
        <form method="POST" action="{{ route('registers.sell', $session) }}" class="card" id="sale">
            @csrf
            <h2>Yeni satış</h2>
            <table>
                <thead>
                    <tr><th>Malzeme</th><th class="num">Etiket fiyatı</th><th class="num">Mağazada</th><th>Miktar</th></tr>
                </thead>
                <tbody>
                    @forelse ($products as $product)
                        <tr>
                            <td>{{ $product['variant']->sku }}<br><span class="muted">{{ $product['variant']->material->name }} · {{ $product['variant']->size }} · {{ $product['variant']->color }}</span></td>
                            <td class="num">{{ number_format($product['variant']->material->retailPrice(), 2, ',', '.') }} ₺</td>
                            <td class="num">{{ $product['stock'] }}</td>
                            <td><input type="number" name="quantities[{{ $product['variant']->id }}]" value="{{ old('quantities.' . $product['variant']->id) }}" min="0" data-price="{{ $product['variant']->material->retailPrice() }}" aria-label="{{ $product['variant']->sku }} miktar"></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="muted">Bu mağazada stok yok. Önce Transfer ile mal gönder.</td></tr>
                    @endforelse
                </tbody>
            </table>
            @if ($products->isNotEmpty())
                <p>Ödenecek: <strong id="total">0,00 ₺</strong></p>
                <div class="actions">
                    <button type="submit" name="payment_method" value="cash" class="btn">Nakit al</button>
                    <button type="submit" name="payment_method" value="card" class="btn btn-light">Karttan çek</button>
                </div>
            @endif
        </form>

        <form method="GET" action="{{ route('registers.refund.form', $session) }}" class="card">
            <h2>Fişle iade</h2>
            <div class="inline">
                <input name="number" maxlength="20" placeholder="Fiş numarası" aria-label="Fiş numarası" required>
                <button type="submit" class="btn btn-light">Fişi bul</button>
            </div>
        </form>

        <form method="POST" action="{{ route('registers.close', $session) }}" class="card" onsubmit="return confirm('Kasa kapansın mı? Kapandıktan sonra satış yapılamaz.')">
            @csrf
            <h2>Kasayı kapat</h2>
            <p class="muted">Çekmecedeki bütün parayı say, bozuk para dahil. Fark kapanıştan sonra gösterilir.</p>
            <div class="field">
                <label for="counted_cash">Sayılan nakit (₺)</label>
                <input id="counted_cash" type="number" name="counted_cash" min="0" step="0.01" required>
            </div>
            <button type="submit" class="btn btn-danger">Say ve kapat</button>
        </form>

        <script>
            const form = document.getElementById('sale');
            const total = document.getElementById('total');

            const updateTotal = () => {
                const sum = [...form.querySelectorAll('[data-price]')]
                    .reduce((result, input) => result + Number(input.value) * Number(input.dataset.price), 0);
                if (total) total.textContent = sum.toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ₺';
            };

            form.addEventListener('input', updateTotal);
            updateTotal();
        </script>
        @endcan
    @endif

    <div class="card">
        <h2>Fişler</h2>
        <table>
            <thead>
                <tr><th>Fiş</th><th>Saat</th><th>Ürünler</th><th>Ödeme</th><th class="num">Tutar</th><th></th></tr>
            </thead>
            <tbody>
                @forelse ($session->sales as $sale)
                    <tr>
                        <td>{{ $sale->number }}@if ($sale->isReturn())<br><span class="muted">İade</span>@endif</td>
                        <td>{{ $sale->created_at->format('H:i') }}</td>
                        <td>@foreach ($sale->items as $item)<div>{{ $item->quantity }} × {{ $item->variant->sku }}</div>@endforeach</td>
                        <td>{{ $sale->payment_method === 'cash' ? 'Nakit' : 'Kart' }}</td>
                        <td class="num">{{ number_format((float) $sale->gross_amount, 2, ',', '.') }} ₺</td>
                        <td class="num">
                            @if ($session->status === 'open' && ! $sale->isReturn() && auth()->user()->can('operate-register'))
                                <a href="{{ route('registers.refund.form', ['session' => $session, 'number' => $sale->number]) }}">İade al</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">Henüz satış yok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
