<?php

namespace App\Services;

use App\Models\CashSession;
use App\Models\PosSale;
use App\Models\RefundRequest;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Dört göz kuralı: iadeyi isteyen ile onaylayan aynı kişi olamaz.
 * Para ve mal ancak onayla hareket eder.
 */
class RefundRequestService
{
    public function __construct(
        private NumberRangeService $numbers,
        private CashRegisterService $registers,
    ) {
    }

    /** @param  array  $quantities  [ürün id => iade miktarı] */
    public function request(CashSession $session, PosSale $sale, array $quantities, string $reason, User $user): RefundRequest
    {
        if ($quantities === []) {
            throw new DomainException('İade en az bir kalem içermeli.');
        }

        return DB::transaction(function () use ($session, $sale, $quantities, $reason, $user) {
            $session = CashSession::lockForUpdate()->findOrFail($session->id);
            $sale = PosSale::lockForUpdate()->findOrFail($sale->id);

            if ($session->status !== 'open') {
                throw new DomainException('Bu kasa kapanmış.');
            }

            if ($sale->isReturn()) {
                throw new DomainException('İade fişinden iade yapılamaz.');
            }

            if (RefundRequest::where('pos_sale_id', $sale->id)->where('status', 'pending')->exists()) {
                throw new DomainException("{$sale->number} numaralı fiş için onay bekleyen bir istek var.");
            }

            $returnable = $sale->returnableQuantities();

            foreach ($quantities as $variantId => $quantity) {
                $available = $returnable[$variantId] ?? 0;

                if ($quantity <= 0 || $quantity > $available) {
                    throw new DomainException("Geçersiz iade miktarı: $quantity. İade edilebilir: $available.");
                }
            }

            return RefundRequest::create([
                'number' => $this->numbers->next('RR'),
                'cash_session_id' => $session->id,
                'pos_sale_id' => $sale->id,
                'quantities' => $quantities,
                'reason' => $reason,
                'status' => 'pending',
                'requested_by' => $user->id,
            ]);
        });
    }

    public function approve(RefundRequest $request, User $user): PosSale
    {
        return DB::transaction(function () use ($request, $user) {
            $request = $this->lockPending($request, $user);

            // Kurallar (iade miktarı, çekmecedeki nakit) onay anında yeniden kontrol edilir.
            $return = $this->registers->refund($request->session, $request->sale, $request->quantities);

            $request->update([
                'status' => 'approved',
                'return_sale_id' => $return->id,
                'decided_by' => $user->id,
                'decided_at' => now(),
            ]);

            return $return;
        });
    }

    public function reject(RefundRequest $request, User $user): void
    {
        DB::transaction(fn () => $this->lockPending($request, $user)->update([
            'status' => 'rejected',
            'decided_by' => $user->id,
            'decided_at' => now(),
        ]));
    }

    private function lockPending(RefundRequest $request, User $user): RefundRequest
    {
        $request = RefundRequest::lockForUpdate()->findOrFail($request->id);

        if ($request->status !== 'pending') {
            throw new DomainException('Bu istek zaten sonuçlanmış.');
        }

        // Yetkisi olsa bile (yönetici dahil) kimse kendi isteğine karar veremez.
        if ($request->requested_by === $user->id) {
            throw new DomainException('Kendi iade isteğine karar veremezsin. Başka bir yetkili onaylamalı.');
        }

        return $request;
    }
}
