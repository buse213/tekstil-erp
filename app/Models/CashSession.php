<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashSession extends Model
{
    use Auditable;

    protected $fillable = [
        'number', 'warehouse_id', 'status', 'opened_by', 'closed_by',
        'opening_float', 'expected_cash', 'counted_cash', 'closed_at',
    ];

    protected $casts = [
        'opening_float' => 'decimal:2',
        'expected_cash' => 'decimal:2',
        'counted_cash' => 'decimal:2',
        'closed_at' => 'datetime',
    ];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function sales(): HasMany
    {
        return $this->hasMany(PosSale::class);
    }

    public function salesTotal(string $paymentMethod): float
    {
        return round((float) $this->sales()->where('payment_method', $paymentMethod)->sum('gross_amount'), 2);
    }

    // Çekmecede olması gereken = açılıştaki bozuk para + nakit satışlar. Kart satışı çekmeceye girmez.
    public function calculateExpectedCash(): float
    {
        return round((float) $this->opening_float + $this->salesTotal('cash'), 2);
    }

    // Eksi ise kasa açığı, artı ise kasa fazlası.
    public function difference(): float
    {
        return round((float) $this->counted_cash - (float) $this->expected_cash, 2);
    }

    public function auditName(): string
    {
        return 'Kasa';
    }
}
