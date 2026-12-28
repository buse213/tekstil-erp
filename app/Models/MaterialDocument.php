<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class MaterialDocument extends Model
{
    use Auditable;

    protected $fillable = [
        'number', 'movement_type', 'posting_date', 'purchase_order_id',
        'sales_order_id', 'stock_transfer_id', 'stock_count_id', 'pos_sale_id', 'production_order_id',
        'reversed_document_id',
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

    public function auditName(): string
    {
        return match ($this->movement_type) {
            '101' => 'Mal girişi',
            '102' => 'Mal girişi iptali',
            '601' => 'Sevkiyat',
            '602' => 'Sevkiyat iptali',
            '251' => 'Mağaza çıkışı',
            '252' => 'Mağaza iade girişi',
            '303' => 'Transfer çıkışı',
            '304' => 'Transfer iptali',
            '305' => 'Transfer girişi',
            '701' => 'Sayım fazlası',
            '702' => 'Sayım noksanı',
            default => 'Malzeme belgesi',
        };
    }
}
