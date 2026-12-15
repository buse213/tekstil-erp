<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesOrderItem extends Model
{
    protected $fillable = ['sales_order_id', 'material_variant_id', 'quantity', 'unit_price', 'vat_rate'];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price' => 'decimal:2',
        'vat_rate' => 'decimal:2',
    ];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(MaterialVariant::class, 'material_variant_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(MaterialDocumentItem::class);
    }

    public function invoiceItems(): HasMany
    {
        return $this->hasMany(CustomerInvoiceItem::class);
    }

    // Çıkışlar eksi kaydedilir, sevk edilen miktar için işareti çevir.
    public function deliveredQuantity(): int
    {
        return 0 - (int) $this->movements()->sum('quantity');
    }

    public function invoicedQuantity(): int
    {
        return (int) $this->invoiceItems()->sum('quantity');
    }
}
