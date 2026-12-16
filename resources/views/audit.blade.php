@extends('layout')

@section('title', 'İşlem geçmişi')

@section('content')
    <form method="GET" action="{{ route('audit') }}" class="card filters">
        <div>
            <label for="user_id">Kullanıcı</label>
            <select id="user_id" name="user_id">
                <option value="">Hepsi</option>
                @foreach ($users as $user)
                    <option value="{{ $user->id }}" @selected(request('user_id') == $user->id)>{{ $user->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="search">Belge no veya işlem</label>
            <input id="search" name="search" value="{{ request('search') }}" maxlength="50">
        </div>
        <button type="submit" class="btn">Ara</button>
        <a class="btn btn-light" href="{{ route('audit') }}">Temizle</a>
    </form>

    <div class="card">
        <table>
            <thead>
                <tr><th>Zaman</th><th>Kim</th><th>Rol</th><th>Ne yaptı</th><th>Adres</th></tr>
            </thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr>
                        <td>{{ $log->created_at->format('d.m.Y H:i:s') }}</td>
                        <td>{{ $log->user?->name ?? 'Sistem' }}</td>
                        <td>{{ $log->user?->role?->label() }}</td>
                        <td>@if ($log->url())<a href="{{ $log->url() }}">{{ $log->description }}</a>@else{{ $log->description }}@endif</td>
                        <td class="muted">{{ $log->ip_address }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted">Kayıt bulunamadı.</td></tr>
                @endforelse
            </tbody>
        </table>
        <p class="muted" style="margin-bottom: 0">En son 100 kayıt gösterilir. Kayıtlar uygulamadan değiştirilemez.</p>
    </div>
@endsection
