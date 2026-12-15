<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class JournalEntry extends Model
{
    protected $fillable = [
        'number', 'posting_date', 'description', 'source_type', 'source_id', 'reversed_entry_id',
    ];

    protected $casts = ['posting_date' => 'date'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new DomainException('Muhasebe belgesi değiştirilemez.'));
        static::deleting(fn () => throw new DomainException('Muhasebe belgesi silinemez.'));
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
