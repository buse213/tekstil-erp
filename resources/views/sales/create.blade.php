@extends('layout')

@section('title', 'Yeni satış siparişi')

@section('content')
    <form method="POST" action="{{ route('sales.store') }}" class="card">
        @csrf

        <div class="field">
            <label for="partner_id">Müşteri</label>
            <select id="partner_id" name="partner_id" required>
                <option value="">Seç</option>
                @foreach ($customers as $customer)
                    <option value="{{ $customer->id }}" @selected(old('partner_id') == $customer->id)>{{ $customer->code }} {{ $customer->name }}</option>
                @endforeach
            </select>
        </div>

        <table>
            <thead>
                <tr><th>Malzeme</th><th>Miktar</th><th>KDV hariç fiyat (₺)</th><th></th></tr>
            </thead>
            <tbody id="lines">
                @foreach (array_values(old('items', [[]])) as $i => $line)
                    <tr>
                        <td>
                            <select name="items[{{ $i }}][material_variant_id]" aria-label="Malzeme" required>
                                <option value="">Seç</option>
                                @foreach ($variants as $variant)
                                    <option value="{{ $variant->id }}" data-price="{{ $variant->material->sale_price }}" @selected(($line['material_variant_id'] ?? null) == $variant->id)>{{ $variant->sku }} · {{ $variant->material->name }} (stok: {{ (int) $variant->movements_sum_quantity }})</option>
                                @endforeach
                            </select>
                        </td>
                        <td><input type="number" name="items[{{ $i }}][quantity]" value="{{ $line['quantity'] ?? '' }}" min="1" aria-label="Miktar" required></td>
                        <td><input type="number" name="items[{{ $i }}][unit_price]" value="{{ $line['unit_price'] ?? '' }}" min="0" step="0.01" aria-label="Birim fiyat" required></td>
                        <td><button type="button" class="btn btn-danger" data-remove>Sil</button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="actions">
            <button type="button" class="btn btn-light" id="add-line">Satır ekle</button>
            <button type="submit" class="btn">Siparişi oluştur</button>
        </div>
    </form>

    <script>
        const lines = document.getElementById('lines');
        let next = lines.rows.length;

        document.getElementById('add-line').addEventListener('click', () => {
            const row = lines.rows[0].cloneNode(true);
            row.querySelectorAll('input, select').forEach((field) => {
                field.name = field.name.replace(/\[\d+\]/, `[${next}]`);
                field.value = '';
            });
            next++;
            lines.appendChild(row);
        });

        // Malzeme seçilince satış fiyatını doldur.
        lines.addEventListener('change', (event) => {
            if (event.target.matches('select')) {
                event.target.closest('tr').querySelector('[name$="[unit_price]"]').value =
                    event.target.selectedOptions[0].dataset.price ?? '';
            }
        });

        lines.addEventListener('click', (event) => {
            if (event.target.matches('[data-remove]') && lines.rows.length > 1) {
                event.target.closest('tr').remove();
            }
        });
    </script>
@endsection
