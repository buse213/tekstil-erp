@extends('layout')

@section('title', 'Giriş')

@section('content')
    <form method="POST" action="{{ route('login.store') }}" class="card">
        @csrf
        <div class="field">
            <label for="email">E-posta</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
        </div>
        <div class="field">
            <label for="password">Şifre</label>
            <input id="password" type="password" name="password" autocomplete="current-password" required>
        </div>
        <button type="submit" class="btn">Giriş yap</button>
    </form>
@endsection
