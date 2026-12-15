@extends('layout')

@section('title', 'Muhasebe')

@section('content')
    <div class="card">
        <h2>Mizan</h2>
        <table>
            <thead>
                <tr><th>Hesap</th><th>Ad</th><th class="num">Borç</th><th class="num">Alacak</th><th class="num">Bakiye</th></tr>
            </thead>
            <tbody>
                @php($totalDebit = 0)
                @php($totalCredit = 0)
                @foreach ($accounts as $account)
                    @php($debit = (float) $account->lines_sum_debit)
                    @php($credit = (float) $account->lines_sum_credit)
                    @php($totalDebit += $debit)
                    @php($totalCredit += $credit)
                    <tr>
                        <td>{{ $account->code }}</td>
                        <td>{{ $account->name }}</td>
                        <td class="num">{{ number_format($debit, 2, ',', '.') }}</td>
                        <td class="num">{{ number_format($credit, 2, ',', '.') }}</td>
                        <td class="num">{{ number_format($debit - $credit, 2, ',', '.') }}</td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td></td>
                    <td>Toplam</td>
                    <td class="num">{{ number_format($totalDebit, 2, ',', '.') }}</td>
                    <td class="num">{{ number_format($totalCredit, 2, ',', '.') }}</td>
                    <td class="num">{{ number_format($totalDebit - $totalCredit, 2, ',', '.') }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="card">
        <h2>Muhasebe belgeleri</h2>
        <table>
            <thead>
                <tr><th>Belge</th><th>Tarih</th><th>Açıklama</th><th>Hesap</th><th class="num">Borç</th><th class="num">Alacak</th></tr>
            </thead>
            <tbody>
                @forelse ($entries as $entry)
                    @foreach ($entry->lines as $line)
                        <tr>
                            <td>{{ $loop->first ? $entry->number : '' }}</td>
                            <td>{{ $loop->first ? $entry->posting_date->format('d.m.Y') : '' }}</td>
                            <td>{{ $loop->first ? $entry->description : '' }}</td>
                            <td>{{ $line->account->code }} {{ $line->account->name }}</td>
                            <td class="num">{{ $line->debit > 0 ? number_format((float) $line->debit, 2, ',', '.') : '' }}</td>
                            <td class="num">{{ $line->credit > 0 ? number_format((float) $line->credit, 2, ',', '.') : '' }}</td>
                        </tr>
                    @endforeach
                @empty
                    <tr><td colspan="6" class="muted">Henüz belge yok. Mal girişi yapınca kendiliğinden oluşur.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
