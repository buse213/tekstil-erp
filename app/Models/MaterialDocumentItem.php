<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaterialDocumentItem extends Model
{
    protected $fillable = [
        'material_document_id', 'material_variant_id', 'purchase_order_item_id',
        'sales_order_item_id', 'warehouse_id', 'quantity', 'unit_cost',
    ];

    protected $casts = ['quantity' => 'integer', 'unit_cost' => 'decimal:2'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new DomainException('Stok hareketi değiştirilemez.'));
        static::deleting(fn () => throw new DomainException('Stok hareketi silinemez.'));
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(MaterialVariant::class, 'material_variant_id');
    }
}
