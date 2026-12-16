<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasPayments;
use App\Models\Concerns\Reversible;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class SupplierInvoice extends Model
{
    use Auditable, HasPayments, Reversible;

    protected $fillable = [
        'number', 'vendor_invoice_number', 'partner_id', 'purchase_order_id',
        'posting_date', 'net_amount', 'vat_amount', 'gross_amount', 'reversed_id',
    ];

    protected $casts = [
        'posting_date' => 'date',
        'net_amount' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'gross_amount' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new DomainException('Kaydedilmiş fatura değiştirilemez.'));
        static::deleting(fn () => throw new DomainException('Kaydedilmiş fatura silinemez.'));
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SupplierInvoiceItem::class);
    }

    public function journalEntry(): MorphOne
    {
        return $this->morphOne(JournalEntry::class, 'source');
    }

    public function auditName(): string
    {
        return $this->isReversal() ? 'Satıcı faturası iptali' : 'Satıcı faturası';
    }
}
