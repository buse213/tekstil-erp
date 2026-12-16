<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosSaleItem extends Model
{
    protected $fillable = ['pos_sale_id', 'material_variant_id', 'quantity', 'unit_price', 'vat_rate'];

    protected $casts = ['quantity' => 'integer', 'unit_price' => 'decimal:2', 'vat_rate' => 'decimal:2'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new DomainException('Fiş kalemi değiştirilemez.'));
        static::deleting(fn () => throw new DomainException('Fiş kalemi silinemez.'));
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(MaterialVariant::class, 'material_variant_id');
    }
}
