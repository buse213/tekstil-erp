@extends('layout')

@section('title', 'Ödemeler')

@section('content')
    @php
        $tables = [
            ['title' => 'Müşterilerden alacaklar', 'invoices' => $customerInvoices, 'route' => 'payments.collect', 'button' => 'Tahsil et', 'empty' => 'Açık alacak yok.'],
            ['title' => 'Satıcılara borçlar', 'invoices' => $supplierInvoices, 'route' => 'payments.pay', 'button' => 'Öde', 'empty' => 'Açık borç yok.'],
        ];
    @endphp

    <div class="stats">
        <div class="card"><span>Banka (102)</span><strong>{{ number_format($bank, 2, ',', '.') }} ₺</strong></div>
        @foreach ($tables as $table)
            <div class="card"><span>{{ $table['title'] }}</span><strong>{{ number_format($table['invoices']->sum(fn ($invoice) => $invoice->openAmount()), 2, ',', '.') }} ₺</strong></div>
        @endforeach
    </div>

    @foreach ($tables as $table)
        <div class="card">
            <h2>{{ $table['title'] }}</h2>
            <table>
                <thead>
                    <tr><th>Fatura</th><th>Cari</th><th>Tarih</th><th class="num">Fatura tutarı</th><th class="num">Açık tutar</th><th>Tutar (₺)</th></tr>
                </thead>
                <tbody>
                    @forelse ($table['invoices'] as $invoice)
                        <tr>
                            <td>{{ $invoice->number }}</td>
                            <td>{{ $invoice->partner->name }}</td>
                            <td>{{ $invoice->posting_date->format('d.m.Y') }}</td>
                            <td class="num">{{ number_format((float) $invoice->gross_amount, 2, ',', '.') }} ₺</td>
                            <td class="num">{{ number_format($invoice->openAmount(), 2, ',', '.') }} ₺</td>
                            <td>
                                <form method="POST" action="{{ route($table['route'], $invoice) }}" class="inline">
                                    @csrf
                                    <input type="number" name="amount" value="{{ number_format($invoice->openAmount(), 2, '.', '') }}" min="0.01" step="0.01" aria-label="Tutar" required>
                                    <button type="submit" class="btn">{{ $table['button'] }}</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="muted">{{ $table['empty'] }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endforeach

    <div class="card">
        <h2>Son hareketler</h2>
        <table>
            <thead>
                <tr><th>Belge</th><th>Tür</th><th>Cari</th><th>Fatura</th><th>Tarih</th><th class="num">Tutar</th><th>Muhasebe belgesi</th><th></th></tr>
            </thead>
            <tbody>
                @forelse ($payments as $payment)
                    <tr>
                        <td>{{ $payment->number }}</td>
                        <td>{{ $payment->invoice instanceof \App\Models\CustomerInvoice ? 'Tahsilat' : 'Ödeme' }}</td>
                        <td>{{ $payment->partner->name }}</td>
                        <td>{{ $payment->invoice->number }}</td>
                        <td>{{ $payment->posting_date->format('d.m.Y') }}</td>
                        <td class="num">{{ number_format((float) $payment->amount, 2, ',', '.') }} ₺</td>
                        <td>{{ $payment->journalEntry?->number ?? 'Yok' }}</td>
                        <td class="num">
                            @if ($payment->isReversal())
                                <span class="muted">İptal belgesi</span>
                            @elseif ($payment->isReversed())
                                <span class="muted">İptal edildi</span>
                            @elseif (auth()->user()->can('record-payment'))
                                <form method="POST" action="{{ route('payments.reverse', $payment) }}" onsubmit="return confirm('Bu belge iptal edilsin mi?')">
                                    @csrf
                                    <button type="submit" class="btn btn-danger">İptal et</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="muted">Henüz ödeme veya tahsilat yok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
