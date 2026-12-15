<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MaterialVariant extends Model
{
    protected $fillable = ['material_id', 'sku', 'size', 'color', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(MaterialDocumentItem::class);
    }

    // Stok = hareketlerin toplamı
    public function stock(): int
    {
        return (int) $this->movements()->sum('quantity');
    }
}
