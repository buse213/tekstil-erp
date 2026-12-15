<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalLine extends Model
{
    protected $fillable = ['journal_entry_id', 'account_id', 'debit', 'credit'];

    protected $casts = ['debit' => 'decimal:2', 'credit' => 'decimal:2'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new DomainException('Muhasebe kalemi değiştirilemez.'));
        static::deleting(fn () => throw new DomainException('Muhasebe kalemi silinemez.'));
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
