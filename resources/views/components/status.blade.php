@props(['value'])
@php
    $labels = ['open' => 'Açık', 'partial' => 'Kısmi teslim', 'completed' => 'Tamamlandı', '101' => '101 Mal girişi', '102' => '102 İptal'];
@endphp
<span class="badge badge-{{ $value }}">{{ $labels[$value] ?? $value }}</span>
