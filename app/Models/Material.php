<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Material extends Model
{
    protected $fillable = ['code', 'name', 'unit', 'sale_price', 'vat_rate', 'is_active'];

    protected $casts = [
        'sale_price' => 'decimal:2',
        'vat_rate' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function variants(): HasMany
    {
        return $this->hasMany(MaterialVariant::class);
    }

    // Etiket fiyatı: KDV dahil. sale_price ise KDV hariçtir.
    public function retailPrice(): float
    {
        return round((float) $this->sale_price * (1 + (float) $this->vat_rate / 100), 2);
    }
}
