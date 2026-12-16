@extends('layout')

@section('title', 'Yeni transfer')

@section('content')
    <form method="POST" action="{{ route('transfers.store') }}" class="card">
        @csrf

        @foreach (['from_warehouse_id' => 'Gönderen depo', 'to_warehouse_id' => 'Alan depo'] as $field => $label)
            <div class="field">
                <label for="{{ $field }}">{{ $label }}</label>
                <select id="{{ $field }}" name="{{ $field }}" required>
                    <option value="">Seç</option>
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" @selected(old($field) == $warehouse->id)>{{ $warehouse->code }} {{ $warehouse->name }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach

        <table>
            <thead>
                <tr><th>Malzeme</th><th>Miktar</th><th></th></tr>
            </thead>
            <tbody id="lines">
                @foreach (array_values(old('items', [[]])) as $i => $line)
                    <tr>
                        <td>
                            <select name="items[{{ $i }}][material_variant_id]" aria-label="Malzeme" required>
                                <option value="">Seç</option>
                                @foreach ($variants as $variant)
                                    <option value="{{ $variant->id }}" @selected(($line['material_variant_id'] ?? null) == $variant->id)>{{ $variant->sku }} · {{ $variant->material->name }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td><input type="number" name="items[{{ $i }}][quantity]" value="{{ $line['quantity'] ?? '' }}" min="1" aria-label="Miktar" required></td>
                        <td><button type="button" class="btn btn-danger" data-remove>Sil</button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="actions">
            <button type="button" class="btn btn-light" id="add-line">Satır ekle</button>
            <button type="submit" class="btn">Yola çıkar</button>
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

        lines.addEventListener('click', (event) => {
            if (event.target.matches('[data-remove]') && lines.rows.length > 1) {
                event.target.closest('tr').remove();
            }
        });
    </script>
@endsection
