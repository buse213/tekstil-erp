<?php

namespace App\Services;

use App\Models\CashSession;
use App\Models\MaterialDocument;
use App\Models\MaterialVariant;
use App\Models\PosSale;
use App\Models\PosSaleItem;
use App\Models\RefundRequest;
use App\Models\User;
use App\Models\Warehouse;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Mağaza kasası: aç -> sat / iade al -> say ve kapat. */
class CashRegisterService
{
    // Nakit çekmeceye (100), kart bankadan gelecek alacağa (108) yazılır.
    private const PAYMENT_ACCOUNTS = ['cash' => '100', 'card' => '108'];

    public function __construct(
        private NumberRangeService $numbers,
        private AccountingService $accounting,
    ) {
    }

    public function open(Warehouse $store, User $user, float $openingFloat): CashSession
    {
        if ($store->type !== 'store') {
            throw new DomainException('Kasa yalnızca mağazada açılır.');
        }

        if ($openingFloat < 0) {
            throw new DomainException('Açılış parası eksi olamaz.');
        }

        return DB::transaction(function () use ($store, $user, $openingFloat) {
            Warehouse::lockForUpdate()->findOrFail($store->id);

            if (CashSession::where('warehouse_id', $store->id)->where('status', 'open')->exists()) {
                throw new DomainException("{$store->name} kasası zaten açık.");
            }

            $session = CashSession::create([
                'number' => $this->numbers->next('KS'),
                'warehouse_id' => $store->id,
                'status' => 'open',
                'opened_by' => $user->id,
                'opening_float' => round($openingFloat, 2),
            ]);

            // Bozuk para bankadan çekilip çekmeceye konur.
            $this->transferMoney($session, 'Kasa açılışı', from: '102', to: '100', amount: round($openingFloat, 2));

            return $session;
        });
    }

    /**
     * Tek işlemde satış: fiş + stok çıkışı (251) + maliyet + gelir.
     *
     * @param  array  $lines  [['material_variant_id' => 1, 'quantity' => 2], ...]
     */
    public function sell(CashSession $session, array $lines, string $paymentMethod): PosSale
    {
        if (! isset(self::PAYMENT_ACCOUNTS[$paymentMethod])) {
            throw new DomainException('Ödeme türü nakit veya kart olmalı.');
        }

        if ($lines === []) {
            throw new DomainException('Fiş en az bir kalem içermeli.');
        }

        return DB::transaction(function () use ($session, $lines, $paymentMethod) {
            $session = $this->lockOpen($session);
            $store = $session->warehouse;

            $items = [];
            $movements = [];
            $sold = [];
            $net = $vat = $cost = 0;

            foreach ($lines as $line) {
                $variant = MaterialVariant::with('material')->lockForUpdate()->findOrFail($line['material_variant_id']);
                $quantity = (int) $line['quantity'];
                $available = $variant->stock($store) - ($sold[$variant->id] ?? 0);

                if ($quantity <= 0 || $quantity > $available) {
                    throw new DomainException("{$variant->sku}: {$store->name} stoğu yetersiz. Mevcut: $available.");
                }

                $sold[$variant->id] = ($sold[$variant->id] ?? 0) + $quantity;

                // Fiyatı kasiyer değil sistem belirler. Etiket KDV dahildir, KDV içinden ayrılır.
                $vatRate = (float) $variant->material->vat_rate;
                $price = $variant->material->retailPrice();
                $lineGross = round($quantity * $price, 2);
                $lineNet = round($lineGross / (1 + $vatRate / 100), 2);

                $net += $lineNet;
                $vat += $lineGross - $lineNet;

                $unitCost = $variant->averageCost();
                $cost += $quantity * $unitCost;

                $items[] = [
                    'material_variant_id' => $variant->id,
                    'quantity' => $quantity,
                    'unit_price' => $price,
                    'vat_rate' => $vatRate,
                ];
                $movements[] = [
                    'material_variant_id' => $variant->id,
                    'warehouse_id' => $store->id,
                    'quantity' => -$quantity,
                    'unit_cost' => $unitCost,
                ];
            }

            $net = round($net, 2);
            $vat = round($vat, 2);
            $gross = round($net + $vat, 2);

            $sale = PosSale::create([
                'number' => $this->numbers->next('PS'),
                'cash_session_id' => $session->id,
                'payment_method' => $paymentMethod,
                'posting_date' => today(),
                'net_amount' => $net,
                'vat_amount' => $vat,
                'gross_amount' => $gross,
            ]);
            $sale->items()->createMany($items);

            $document = MaterialDocument::create([
                'number' => $this->numbers->next('MD'),
                'movement_type' => '251',
                'posting_date' => today(),
                'pos_sale_id' => $sale->id,
            ]);
            $document->items()->createMany($movements);

            $revenue = [
                ['account' => self::PAYMENT_ACCOUNTS[$paymentMethod], 'debit' => $gross],
                ['account' => '600', 'credit' => $net],
            ];

            if ($vat > 0) {
                $revenue[] = ['account' => '391', 'credit' => $vat];
            }

            $this->accounting->post("Mağaza satışı {$sale->number}", $sale, $revenue);

            if ($cost > 0) {
                $this->accounting->post("Mağaza satışı {$sale->number} maliyeti", $document, [
                    ['account' => '621', 'debit' => $cost],
                    ['account' => '153', 'credit' => $cost],
                ]);
            }

            return $sale;
        });
    }

    /**
     * İade: fişi silmez, eksi tutarlı yeni fiş açar. Mal stoğa (252), para müşteriye döner.
     *
     * @param  array  $quantities  [ürün id => iade miktarı]
     */
    public function refund(CashSession $session, PosSale $sale, array $quantities): PosSale
    {
        if ($quantities === []) {
            throw new DomainException('İade en az bir kalem içermeli.');
        }

        return DB::transaction(function () use ($session, $sale, $quantities) {
            $session = $this->lockOpen($session);
            $sale = PosSale::lockForUpdate()->findOrFail($sale->id); // aynı fiş iki kasadan birden iade edilemesin

            if ($sale->isReturn()) {
                throw new DomainException('İade fişinden iade yapılamaz.');
            }

            $returnable = $sale->returnableQuantities();
            $soldItems = $sale->items->keyBy('material_variant_id');
            $movements = MaterialDocument::where('pos_sale_id', $sale->id)->firstOrFail()->items->keyBy('material_variant_id');

            $items = [];
            $returnMovements = [];
            $net = $gross = $cost = 0;

            foreach ($quantities as $variantId => $quantity) {
                $available = $returnable[$variantId] ?? 0;

                if ($quantity <= 0 || $quantity > $available) {
                    throw new DomainException("Geçersiz iade miktarı: $quantity. İade edilebilir: $available.");
                }

                $item = $soldItems[$variantId];
                $alreadyReturned = $item->quantity - $available;

                // Önceki iadelerle farkı alınır: parça parça iadede kuruş farkı birikmez.
                [$netBefore, $grossBefore] = $this->amounts($item, $alreadyReturned);
                [$netAfter, $grossAfter] = $this->amounts($item, $alreadyReturned + $quantity);
                $net += $netAfter - $netBefore;
                $gross += $grossAfter - $grossBefore;

                // Mal, çıktığı maliyetle geri girer.
                $unitCost = (float) $movements[$variantId]->unit_cost;
                $cost += $quantity * $unitCost;

                $items[] = [
                    'material_variant_id' => $variantId,
                    'quantity' => -$quantity,
                    'unit_price' => $item->unit_price,
                    'vat_rate' => $item->vat_rate,
                ];
                $returnMovements[] = [
                    'material_variant_id' => $variantId,
                    'warehouse_id' => $session->warehouse_id,
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                ];
            }

            $net = round($net, 2);
            $gross = round($gross, 2);
            $vat = round($gross - $net, 2);

            if ($sale->payment_method === 'cash' && $gross > $session->calculateExpectedCash()) {
                throw new DomainException('Çekmecede iade için yeterli nakit yok.');
            }

            // Para, ödendiği yoldan geri verilir: nakit nakde, kart karta.
            $return = PosSale::create([
                'number' => $this->numbers->next('PS'),
                'cash_session_id' => $session->id,
                'original_sale_id' => $sale->id,
                'payment_method' => $sale->payment_method,
                'posting_date' => today(),
                'net_amount' => -$net,
                'vat_amount' => -$vat,
                'gross_amount' => -$gross,
            ]);
            $return->items()->createMany($items);

            $document = MaterialDocument::create([
                'number' => $this->numbers->next('MD'),
                'movement_type' => '252',
                'posting_date' => today(),
                'pos_sale_id' => $return->id,
            ]);
            $document->items()->createMany($returnMovements);

            $lines = [['account' => '610', 'debit' => $net]];

            if ($vat > 0) {
                $lines[] = ['account' => '191', 'debit' => $vat];
            }

            $lines[] = ['account' => self::PAYMENT_ACCOUNTS[$sale->payment_method], 'credit' => $gross];

            $this->accounting->post("Mağaza iadesi {$return->number}", $return, $lines);

            if ($cost > 0) {
                $this->accounting->post("Mağaza iadesi {$return->number} maliyeti", $document, [
                    ['account' => '153', 'debit' => $cost],
                    ['account' => '621', 'credit' => $cost],
                ]);
            }

            return $return;
        });
    }

    /** @return array{0: float, 1: float}  KDV hariç ve KDV dahil tutar */
    private function amounts(PosSaleItem $item, int $quantity): array
    {
        $gross = round($quantity * (float) $item->unit_price, 2);

        return [round($gross / (1 + (float) $item->vat_rate / 100), 2), $gross];
    }

    /** Kapanış: farkı yazar, çekmecedeki paranın tamamını bankaya yatırır. */
    public function close(CashSession $session, User $user, float $countedCash): CashSession
    {
        if ($countedCash < 0) {
            throw new DomainException('Sayılan para eksi olamaz.');
        }

        return DB::transaction(function () use ($session, $user, $countedCash) {
            $session = $this->lockOpen($session);

            if (RefundRequest::where('cash_session_id', $session->id)->where('status', 'pending')->exists()) {
                throw new DomainException('Onay bekleyen iade var. Kasa kapanmadan önce onaylanmalı veya reddedilmeli.');
            }

            $session->update([
                'status' => 'closed',
                'closed_by' => $user->id,
                'closed_at' => now(),
                'expected_cash' => $session->calculateExpectedCash(),
                'counted_cash' => round($countedCash, 2),
            ]);

            $difference = $session->difference();

            if ($difference < 0) {
                $this->transferMoney($session, 'Kasa açığı', from: '100', to: '197', amount: -$difference);
            } elseif ($difference > 0) {
                $this->transferMoney($session, 'Kasa fazlası', from: '397', to: '100', amount: $difference);
            }

            $this->transferMoney($session, 'Kasadan bankaya', from: '100', to: '102', amount: round($countedCash, 2));

            return $session;
        });
    }

    private function lockOpen(CashSession $session): CashSession
    {
        $session = CashSession::lockForUpdate()->findOrFail($session->id);

        if ($session->status !== 'open') {
            throw new DomainException('Bu kasa kapanmış.');
        }

        return $session;
    }

    private function transferMoney(CashSession $session, string $description, string $from, string $to, float $amount): void
    {
        if ($amount <= 0) {
            return;
        }

        $this->accounting->post("$description {$session->number}", $session, [
            ['account' => $to, 'debit' => $amount],
            ['account' => $from, 'credit' => $amount],
        ]);
    }
}
