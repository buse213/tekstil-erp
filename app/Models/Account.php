<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    protected $fillable = ['code', 'name'];

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    // Bakiye = borç toplamı - alacak toplamı
    public function balance(): float
    {
        return round((float) $this->lines()->sum('debit') - (float) $this->lines()->sum('credit'), 2);
    }
}
