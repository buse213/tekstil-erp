@props(['value'])
@php
    $labels = ['open' => 'Açık', 'partial' => 'Kısmi', 'completed' => 'Tamamlandı', '101' => '101 Mal girişi', '102' => '102 İptal', '601' => '601 Sevkiyat', '602' => '602 İptal'];
@endphp
<span class="badge badge-{{ $value }}">{{ $labels[$value] ?? $value }}</span>
