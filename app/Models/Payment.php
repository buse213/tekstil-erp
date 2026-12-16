<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Payment extends Model
{
    use Auditable;

    protected $fillable = ['number', 'invoice_type', 'invoice_id', 'partner_id', 'posting_date', 'amount'];

    protected $casts = ['posting_date' => 'date', 'amount' => 'decimal:2'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new DomainException('Ödeme belgesi değiştirilemez.'));
        static::deleting(fn () => throw new DomainException('Ödeme belgesi silinemez.'));
    }

    public function invoice(): MorphTo
    {
        return $this->morphTo();
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function journalEntry(): MorphOne
    {
        return $this->morphOne(JournalEntry::class, 'source');
    }

    public function auditName(): string
    {
        return $this->invoice_type === SupplierInvoice::class ? 'Ödeme' : 'Tahsilat';
    }
}
