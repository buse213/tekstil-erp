<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · Mini ERP</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font: 15px/1.5 "Segoe UI", system-ui, sans-serif; color: #1c2b36; background: #f3f5f7; }
        a { color: #0a5c8f; text-decoration: none; }
        a:hover { text-decoration: underline; }
        .shell { display: flex; min-height: 100vh; }
        .side { width: 220px; flex-shrink: 0; background: #16303f; padding: 20px 12px; }
        .side b { display: block; color: #fff; font-size: 18px; padding: 0 12px 20px; }
        .side a { display: block; color: #c3d2dc; padding: 10px 12px; border-radius: 6px; margin-bottom: 2px; }
        .side a:hover { background: #21414f; text-decoration: none; }
        .side a.active { background: #2b5266; color: #fff; }
        .user { margin-top: 24px; padding: 16px 12px 0; border-top: 1px solid #2b5266; color: #c3d2dc; font-size: 14px; }
        .user span { display: block; margin-bottom: 8px; }
        .user button { font: inherit; color: #fff; background: none; border: 1px solid #5b7c8d; border-radius: 6px; padding: 6px 12px; cursor: pointer; }
        .user button:hover { background: #21414f; }
        main { flex: 1; min-width: 0; padding: 28px 32px; }
        main.narrow { max-width: 460px; margin: 8vh auto 0; }
        .head { display: flex; justify-content: space-between; align-items: center; gap: 16px; margin-bottom: 20px; }
        h1 { font-size: 24px; margin: 0; }
        h2 { font-size: 17px; margin: 0 0 14px; }
        .card { background: #fff; border: 1px solid #dde3e8; border-radius: 8px; padding: 20px; margin-bottom: 20px; overflow-x: auto; }
        .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 16px; margin-bottom: 20px; }
        .stats .card { margin: 0; }
        .stats span { color: #5a6b78; font-size: 14px; }
        .stats strong { display: block; font-size: 26px; font-variant-numeric: tabular-nums; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-size: 13px; font-weight: 600; color: #5a6b78; }
        th, td { padding: 10px 12px; border-bottom: 1px solid #e8ecef; }
        tr:last-child td { border-bottom: 0; }
        .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .total td { font-weight: 600; border-top: 2px solid #b9c5ce; }
        .muted { color: #5a6b78; }
        .badge { display: inline-block; padding: 2px 10px; border-radius: 12px; font-size: 13px; white-space: nowrap; background: #e4eaee; }
        .badge-partial, .badge-in_transit, .badge-303, .badge-counted, .badge-pending { background: #fdeecb; color: #6f4a00; }
        .badge-completed, .badge-101, .badge-602, .badge-received, .badge-305, .badge-posted, .badge-701, .badge-252, .badge-approved { background: #d8f0e0; color: #13572d; }
        .badge-102, .badge-601, .badge-cancelled, .badge-304, .badge-702, .badge-251, .badge-rejected { background: #fbdedd; color: #8a1f1b; }
        .btn { display: inline-block; border: 1px solid #0a5c8f; background: #0a5c8f; color: #fff; padding: 8px 16px; border-radius: 6px; font: inherit; cursor: pointer; }
        .btn:hover { background: #084a73; text-decoration: none; }
        .btn-light { background: #fff; color: #0a5c8f; }
        .btn-light:hover { background: #eaf2f7; }
        .btn-danger { background: #fff; color: #a32a25; border-color: #d9a5a3; padding: 4px 12px; }
        .btn-danger:hover { background: #fdf0ef; }
        input, select { font: inherit; width: 100%; padding: 8px 10px; border: 1px solid #a9b7c1; border-radius: 6px; background: #fff; }
        input:focus, select:focus, .btn:focus-visible, a:focus-visible { outline: 2px solid #3b94c9; outline-offset: 1px; }
        td input { min-width: 90px; }
        .filters { display: flex; flex-wrap: wrap; align-items: end; gap: 12px; }
        .filters label { display: block; margin-bottom: 4px; font-weight: 600; }
        .filters > div { min-width: 220px; }
        .inline { display: flex; gap: 8px; }
        .inline input { width: 130px; }
        .inline .btn { white-space: nowrap; }
        .field { max-width: 420px; margin-bottom: 20px; }
        .field label { display: block; margin-bottom: 4px; font-weight: 600; }
        .actions { display: flex; gap: 10px; margin-top: 16px; }
        .alert { padding: 12px 16px; border-radius: 6px; margin-bottom: 20px; }
        .alert-ok { background: #d8f0e0; color: #13572d; }
        .alert-error { background: #fbdedd; color: #8a1f1b; }
        @media (max-width: 760px) {
            .shell { display: block; }
            .side { width: auto; padding: 12px; }
            .side b { padding-bottom: 8px; }
            .side a { display: inline-block; }
            main { padding: 20px 16px; }
        }
    </style>
</head>
<body>
<div class="shell">
    @auth
    <nav class="side">
        <b>Mini ERP</b>
        <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'active' : '' }}">Panel</a>
        <a href="{{ route('orders.index') }}" class="{{ request()->routeIs('orders.*') ? 'active' : '' }}">Satınalma</a>
        <a href="{{ route('sales.index') }}" class="{{ request()->routeIs('sales.*') ? 'active' : '' }}">Satış</a>
        @can('view-registers')
        <a href="{{ route('registers.index') }}" class="{{ request()->routeIs('registers.*') ? 'active' : '' }}">Kasa</a>
        <a href="{{ route('refund-requests.index') }}" class="{{ request()->routeIs('refund-requests.*') ? 'active' : '' }}">İade istekleri</a>
        @endcan
        <a href="{{ route('stock') }}" class="{{ request()->routeIs('stock') ? 'active' : '' }}">Stok</a>
        <a href="{{ route('transfers.index') }}" class="{{ request()->routeIs('transfers.*') ? 'active' : '' }}">Transfer</a>
        @can('transfer-stock')
        <a href="{{ route('replenishment') }}" class="{{ request()->routeIs('replenishment') ? 'active' : '' }}">İkmal</a>
        @endcan
        <a href="{{ route('counts.index') }}" class="{{ request()->routeIs('counts.*') ? 'active' : '' }}">Sayım</a>
        @can('view-accounting')
        <a href="{{ route('accounting') }}" class="{{ request()->routeIs('accounting') ? 'active' : '' }}">Muhasebe</a>
        @endcan
        @can('record-payment')
        <a href="{{ route('payments') }}" class="{{ request()->routeIs('payments') ? 'active' : '' }}">Ödemeler</a>
        @endcan
        @can('view-audit-log')
        <a href="{{ route('audit') }}" class="{{ request()->routeIs('audit') ? 'active' : '' }}">İşlem geçmişi</a>
        @endcan
        <form method="POST" action="{{ route('logout') }}" class="user">
            @csrf
            <span>{{ auth()->user()->name }}</span>
            <button type="submit">Çıkış yap</button>
        </form>
    </nav>
    @endauth
    <main @guest class="narrow" @endguest>
        <div class="head">
            <h1>@yield('title')</h1>
            <div>@yield('action')</div>
        </div>

        @if (session('success'))
            <div class="alert alert-ok">{{ session('success') }}</div>
        @endif

        @if ($errors->any())
            <div class="alert alert-error">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        @yield('content')
    </main>
</div>
</body>
</html>
