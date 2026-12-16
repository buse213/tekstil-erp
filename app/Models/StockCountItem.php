<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockCountItem extends Model
{
    protected $fillable = ['stock_count_id', 'material_variant_id', 'book_quantity', 'counted_quantity', 'unit_cost'];

    protected $casts = [
        'book_quantity' => 'integer',
        'counted_quantity' => 'integer',
        'unit_cost' => 'decimal:2',
    ];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(MaterialVariant::class, 'material_variant_id');
    }

    // Fark = sayılan - sistemdeki. Eksi ise noksan, artı ise fazla.
    public function difference(): int
    {
        return (int) $this->counted_quantity - $this->book_quantity;
    }

    // Fark işlendiyse o günkü maliyet, işlenmediyse bugünkü tahmin.
    public function cost(): float
    {
        return (float) ($this->unit_cost ?? $this->variant->valuationCost());
    }
}
