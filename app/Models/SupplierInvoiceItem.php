<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Model;

class SupplierInvoiceItem extends Model
{
    protected $fillable = [
        'supplier_invoice_id', 'purchase_order_item_id', 'quantity', 'unit_price', 'vat_rate',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price' => 'decimal:2',
        'vat_rate' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new DomainException('Fatura kalemi değiştirilemez.'));
        static::deleting(fn () => throw new DomainException('Fatura kalemi silinemez.'));
    }
}
