<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrderItem extends Model
{
    protected $fillable = ['purchase_order_id', 'material_variant_id', 'quantity', 'unit_price'];

    protected $casts = ['quantity' => 'integer', 'unit_price' => 'decimal:2'];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(MaterialVariant::class, 'material_variant_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(MaterialDocumentItem::class);
    }

    public function receivedQuantity(): int
    {
        return (int) $this->movements()->sum('quantity');
    }

    public function invoiceItems(): HasMany
    {
        return $this->hasMany(SupplierInvoiceItem::class);
    }

    public function invoicedQuantity(): int
    {
        return (int) $this->invoiceItems()->sum('quantity');
    }
}
