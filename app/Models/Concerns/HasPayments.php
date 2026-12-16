<?php

namespace App\Models\Concerns;

use App\Models\Payment;
use DomainException;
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

    // İptal edilen ödeme eksi tutarla yazıldığı için toplamdan kendiliğinden düşer.
    public function paidAmount(): float
    {
        return round((float) $this->payments()->sum('amount'), 2);
    }

    // Açık tutar = fatura toplamı - ödenenler. İptal edilmiş faturanın borcu kalmaz.
    public function openAmount(): float
    {
        if ($this->isReversal() || $this->isReversed()) {
            return 0.0;
        }

        return round((float) $this->gross_amount - $this->paidAmount(), 2);
    }

    // Ödenmiş fatura iptal edilirse para ortada kalır: önce ödeme iptal edilmeli.
    public function assertUnpaid(): void
    {
        if ($this->paidAmount() !== 0.0) {
            throw new DomainException('Bu faturanın ödemesi var. Önce ödemeyi iptal et.');
        }
    }
}
