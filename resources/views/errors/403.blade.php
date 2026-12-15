@extends('layout')

@section('title', 'Yetkin yok')

@section('content')
    <div class="card">
        <p>Bu işlem senin rolüne açık değil. Gerekiyorsa yöneticinden iste.</p>
        <a class="btn" href="{{ route('dashboard') }}">Panele dön</a>
    </div>
@endsection
