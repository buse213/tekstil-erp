<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PosSale extends Model
{
    use Auditable;

    protected $fillable = [
        'number', 'cash_session_id', 'payment_method', 'posting_date',
        'net_amount', 'vat_amount', 'gross_amount',
    ];

    protected $casts = [
        'posting_date' => 'date',
        'net_amount' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'gross_amount' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new DomainException('Kesilmiş fiş değiştirilemez.'));
        static::deleting(fn () => throw new DomainException('Kesilmiş fiş silinemez.'));
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'cash_session_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PosSaleItem::class);
    }

    public function auditName(): string
    {
        return 'Mağaza fişi';
    }
}
