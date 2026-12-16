<?php

namespace App\Services;

use App\Models\MaterialDocumentItem;
use App\Models\MaterialVariant;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\Warehouse;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * İkmal önerisi: geçmiş satıştan haftalık talebi tahmin eder, mağazada eksik kalacak miktarı merkezden önerir.
 *
 *   tahmin = son 4 haftanın ağırlıklı ortalaması (yeni hafta daha önemli)
 *   hedef  = tahmin x 2 hafta
 *   öneri  = hedef - mağazadaki stok - yoldaki stok
 */
class ReplenishmentService
{
    // En yeni haftadan en eskiye. Toplamı 10.
    private const WEEK_WEIGHTS = [4, 3, 2, 1];

    // Mağazada kaç haftalık mal bulunsun?
    private const COVER_WEEKS = 2;

    public function __construct(private TransferService $transfers)
    {
    }

    /** @return Collection<int, array> */
    public function suggestions(): Collection
    {
        $main = Warehouse::main();
        $stores = Warehouse::where('type', 'store')->orderBy('id')->get();
        $sales = $this->weeklySales($stores);

        return MaterialVariant::with('material')->where('is_active', true)->orderBy('sku')->get()
            ->flatMap(function (MaterialVariant $variant) use ($main, $stores, $sales) {
                $rows = $stores->map(function (Warehouse $store) use ($variant, $sales) {
                    $weeks = $sales["{$store->id}-{$variant->id}"] ?? array_fill(0, count(self::WEEK_WEIGHTS), 0);
                    $forecast = $this->forecast($weeks);
                    $target = (int) ceil($forecast * self::COVER_WEEKS);
                    $stock = $variant->stock($store);
                    $inTransit = $this->inTransitTo($store, $variant);

                    return [
                        'store' => $store,
                        'variant' => $variant,
                        'weeks' => $weeks,
                        'forecast' => $forecast,
                        'target' => $target,
                        'stock' => $stock,
                        'in_transit' => $inTransit,
                        'need' => max(0, $target - $stock - $inTransit),
                    ];
                });

                $shares = $this->allocate($rows->pluck('need')->all(), max(0, $variant->stock($main)));

                return $rows->map(fn (array $row, int $index) => [...$row, 'suggested' => $shares[$index]]);
            })
            ->filter(fn (array $row) => $row['forecast'] > 0)
            ->values();
    }

    /**
     * Önerileri mağaza başına bir transfere çevirir.
     *
     * @return Collection<int, StockTransfer>
     */
    public function createTransfers(): Collection
    {
        return DB::transaction(function () {
            // Merkezi kilitle: iki kişi aynı anda basarsa ikincisi malı yolda görür.
            $main = Warehouse::lockForUpdate()->findOrFail(Warehouse::main()->id);
            $rows = $this->suggestions()->where('suggested', '>', 0);

            if ($rows->isEmpty()) {
                throw new DomainException('Gönderilecek mal yok: mağazalar yeterli ya da merkezde stok kalmamış.');
            }

            return $rows->groupBy(fn (array $row) => $row['store']->id)
                ->map(fn (Collection $storeRows) => $this->transfers->ship(
                    $main,
                    $storeRows->first()['store'],
                    $storeRows->map(fn (array $row) => [
                        'material_variant_id' => $row['variant']->id,
                        'quantity' => $row['suggested'],
                    ])->values()->all(),
                ))
                ->values();
        });
    }

    /** @param  array<int, int>  $weeks  en yeniden en eskiye */
    public function forecast(array $weeks): float
    {
        $total = 0;

        foreach (self::WEEK_WEIGHTS as $index => $weight) {
            $total += $weeks[$index] * $weight;
        }

        return round($total / array_sum(self::WEEK_WEIGHTS), 1);
    }

    /**
     * Merkezdeki mal herkese yetmiyorsa ihtiyaç oranında paylaştırır.
     *
     * @param  array<int, int>  $needs
     * @return array<int, int>
     */
    public function allocate(array $needs, int $available): array
    {
        $total = array_sum($needs);

        if ($total <= $available) {
            return $needs;
        }

        $exact = array_map(fn (int $need) => $need * $available / $total, $needs);
        $shares = array_map(fn (float|int $share) => (int) floor($share), $exact);

        // Küsurattan artan adetleri, küsuratı en büyük olandan başlayarak dağıt.
        $fractions = array_map(fn ($share, $whole) => $share - $whole, $exact, $shares);
        arsort($fractions);

        foreach (array_slice(array_keys($fractions), 0, $available - array_sum($shares)) as $index) {
            $shares[$index]++;
        }

        return $shares;
    }

    /**
     * Mağazadan müşteriye çıkan mal. Transfer ve sayım farkı satış değildir, sayılmaz.
     *
     * @return array<string, array<int, int>>  "mağaza-ürün" => [bu hafta, geçen hafta, ...]
     */
    private function weeklySales(Collection $stores): array
    {
        $weekCount = count(self::WEEK_WEIGHTS);

        $movements = MaterialDocumentItem::query()
            ->join('material_documents', 'material_documents.id', '=', 'material_document_items.material_document_id')
            ->whereIn('material_documents.movement_type', ['251', '252', '601', '602'])
            ->whereIn('material_document_items.warehouse_id', $stores->pluck('id'))
            ->whereDate('material_documents.posting_date', '>', today()->subDays($weekCount * 7))
            ->get([
                'material_document_items.warehouse_id',
                'material_document_items.material_variant_id',
                'material_document_items.quantity',
                'material_documents.posting_date as sold_on',
            ]);

        $sales = [];

        foreach ($movements as $movement) {
            $key = "{$movement->warehouse_id}-{$movement->material_variant_id}";
            $week = intdiv((int) today()->diffInDays($movement->sold_on, true), 7);

            $sales[$key] ??= array_fill(0, $weekCount, 0);
            $sales[$key][$week] -= $movement->quantity; // çıkış eksi yazılır, satış artı olsun
        }

        return array_map(fn (array $weeks) => array_map(fn (int $sold) => max(0, $sold), $weeks), $sales);
    }

    private function inTransitTo(Warehouse $store, MaterialVariant $variant): int
    {
        return (int) StockTransferItem::where('material_variant_id', $variant->id)
            ->whereIn('stock_transfer_id', StockTransfer::select('id')
                ->where('to_warehouse_id', $store->id)
                ->where('status', 'in_transit'))
            ->sum('quantity');
    }
}
