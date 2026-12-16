<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class MaterialDocument extends Model
{
    protected $fillable = [
        'number', 'movement_type', 'posting_date', 'purchase_order_id',
        'sales_order_id', 'stock_transfer_id', 'stock_count_id', 'pos_sale_id', 'reversed_document_id',
    ];

    protected $casts = ['posting_date' => 'date'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new DomainException('Malzeme belgesi değiştirilemez, ters kayıt oluşturun.'));
        static::deleting(fn () => throw new DomainException('Malzeme belgesi silinemez, ters kayıt oluşturun.'));
    }

    public function posSale(): BelongsTo
    {
        return $this->belongsTo(PosSale::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(MaterialDocumentItem::class);
    }

    public function journalEntry(): MorphOne
    {
        return $this->morphOne(JournalEntry::class, 'source');
    }
}
