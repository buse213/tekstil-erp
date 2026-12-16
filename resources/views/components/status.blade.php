@props(['value'])
@php
    $labels = ['open' => 'Açık', 'partial' => 'Kısmi', 'completed' => 'Tamamlandı', '101' => '101 Mal girişi', '102' => '102 İptal', '601' => '601 Sevkiyat', '602' => '602 İptal',
        'in_transit' => 'Yolda', 'received' => 'Teslim alındı', 'cancelled' => 'İptal edildi',
        '303' => '303 Depo çıkışı', '304' => '304 Çıkış iptali', '305' => '305 Depo girişi',
        'counted' => 'Onay bekliyor', 'posted' => 'İşlendi', '701' => '701 Sayım fazlası', '702' => '702 Sayım noksanı',
        'closed' => 'Kapandı', '251' => '251 Mağaza satışı', '252' => '252 Mağaza iadesi',
        'pending' => 'Onay bekliyor', 'approved' => 'Onaylandı', 'rejected' => 'Reddedildi'];
@endphp
<span class="badge badge-{{ $value }}">{{ $labels[$value] ?? $value }}</span>
