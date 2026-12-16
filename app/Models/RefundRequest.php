<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RefundRequest extends Model
{
    use Auditable;

    protected $fillable = [
        'number', 'cash_session_id', 'pos_sale_id', 'return_sale_id', 'quantities',
        'reason', 'status', 'requested_by', 'decided_by', 'decided_at',
    ];

    protected $casts = ['quantities' => 'array', 'decided_at' => 'datetime'];

    public function session(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'cash_session_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(PosSale::class, 'pos_sale_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    // Müşteriye dönecek tutar.
    public function amount(): float
    {
        $prices = $this->sale->items->pluck('unit_price', 'material_variant_id');

        return round(collect($this->quantities)->map(fn ($quantity, $id) => $quantity * (float) $prices[$id])->sum(), 2);
    }

    public function auditName(): string
    {
        return 'İade isteği';
    }
}
