<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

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

    // Stok = hareketlerin toplamı. Depo verilirse yalnızca o deponun, verilmezse şirketin stoğu.
    public function stock(?Warehouse $warehouse = null): int
    {
        return (int) $this->movements()
            ->when($warehouse, fn ($query) => $query->where('warehouse_id', $warehouse->id))
            ->sum('quantity');
    }

    // Stok değeri = her hareketin miktar x maliyet toplamı
    public function stockValue(): float
    {
        return round((float) $this->movements()->sum(DB::raw('quantity * unit_cost')), 2);
    }

    // Hareketli ortalama maliyet (SAP: MAP)
    public function averageCost(): float
    {
        $stock = $this->stock();

        return $stock > 0 ? round($this->stockValue() / $stock, 2) : 0.0;
    }

    // Sayımda çıkan malın maliyeti: stok sıfırsa ortalama olmaz, son hareketin maliyetini kullan.
    public function valuationCost(): float
    {
        return $this->averageCost() ?: (float) $this->movements()->latest('id')->value('unit_cost');
    }
}
