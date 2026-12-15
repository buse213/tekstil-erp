<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaterialVariant extends Model
{
    protected $fillable = ['material_id', 'sku', 'size', 'color', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }
}
