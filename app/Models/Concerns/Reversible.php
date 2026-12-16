<?php

namespace App\Models\Concerns;

use DomainException;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * İptal edilebilen belge. İptal, belgeyi silmez: eksi tutarlı yeni bir belge açar
 * ve reversed_id ile eskisine bağlar. İkisinin toplamı sıfırdır.
 */
trait Reversible
{
    // Bu belgeyi iptal eden belge (varsa).
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversed_id');
    }

    public function isReversal(): bool
    {
        return $this->reversed_id !== null;
    }

    public function isReversed(): bool
    {
        return $this->relationLoaded('reversal') ? $this->reversal !== null : $this->reversal()->exists();
    }

    public function assertReversible(): void
    {
        if ($this->isReversal()) {
            throw new DomainException('İptal belgesi yeniden iptal edilemez.');
        }

        if ($this->isReversed()) {
            throw new DomainException("{$this->number} zaten iptal edilmiş.");
        }
    }
}
