<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesOrder extends Model
{
    use Auditable;

    protected $fillable = ['number', 'partner_id', 'order_date', 'status', 'external_ref'];

    protected $casts = ['order_date' => 'date'];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesOrderItem::class);
    }

    // Durum, sevk edilen miktardan hesaplanır.
    public function refreshStatus(): void
    {
        $ordered = (int) $this->items()->sum('quantity');
        $delivered = $this->items()->get()->sum(fn ($item) => $item->deliveredQuantity());

        $this->update(['status' => match (true) {
            $delivered === 0 => 'open',
            $delivered < $ordered => 'partial',
            default => 'completed',
        }]);
    }

    public function auditName(): string
    {
        return 'Satış siparişi';
    }

    protected function auditsStatus(): bool
    {
        return false;
    }
}
