<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    use Auditable;

    protected $fillable = ['number', 'partner_id', 'order_date', 'status'];

    protected $casts = ['order_date' => 'date'];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    // Durum elle seçilmez, teslim alınan miktardan hesaplanır.
    public function refreshStatus(): void
    {
        $ordered = (int) $this->items()->sum('quantity');
        $received = $this->items()->get()->sum(fn ($item) => $item->receivedQuantity());

        $this->update(['status' => match (true) {
            $received === 0 => 'open',
            $received < $ordered => 'partial',
            default => 'completed',
        }]);
    }

    public function auditName(): string
    {
        return 'Satınalma siparişi';
    }

    protected function auditsStatus(): bool
    {
        return false;
    }
}
