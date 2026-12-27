<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ProductionOrder extends Model
{
    use Auditable;

    protected $fillable = [
        'number', 'material_variant_id', 'quantity', 'unit_cost', 'due_date', 'status', 'completed_quantity',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'completed_quantity' => 'integer',
        'unit_cost' => 'decimal:2',
        'due_date' => 'date',
    ];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(MaterialVariant::class, 'material_variant_id');
    }

    public function document(): HasOne
    {
        return $this->hasOne(MaterialDocument::class);
    }

    public function auditName(): string
    {
        return 'Üretim emri';
    }

    protected function auditStatusLabel(): string
    {
        return $this->status === 'completed' ? "tamamlandı ({$this->completed_quantity} adet)" : $this->status;
    }
}
