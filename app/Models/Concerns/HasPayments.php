<?php

namespace App\Models\Concerns;

use App\Models\Payment;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Satıcı ve müşteri faturasının ortak davranışı: ikisi de parça parça ödenebilir.
 *
 * @property string $gross_amount
 */
trait HasPayments
{
    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'invoice');
    }

    // Açık tutar = fatura toplamı - ödenenler. Ayrı bir sütunda saklanmaz.
    public function openAmount(): float
    {
        return round((float) $this->gross_amount - (float) $this->payments()->sum('amount'), 2);
    }
}

