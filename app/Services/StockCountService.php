<?php

namespace App\Services;

use App\Models\MaterialDocument;
use App\Models\MaterialVariant;
use App\Models\StockCount;
use App\Models\Warehouse;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sayım üç adımdır: aç -> say -> farkı işle.
 * Sayan (depocu) ile farkı onaylayan (muhasebeci) farklı kişilerdir.
 */
class StockCountService
{
    public function __construct(
        private NumberRangeService $numbers,
        private AccountingService $accounting,
    ) {
    }

    /** Sayımı açar ve o anki sistem stoğunun fotoğrafını çeker. */
    public function open(Warehouse $warehouse): StockCount
    {
        if ($warehouse->type === 'transit') {
            throw new DomainException('Yoldaki stok sayılamaz.');
        }

        return DB::transaction(function () use ($warehouse) {
            Warehouse::lockForUpdate()->findOrFail($warehouse->id);

            $active = StockCount::where('warehouse_id', $warehouse->id)->whereIn('status', ['open', 'counted'])->first();

            if ($active) {
                throw new DomainException("{$warehouse->name} için bitmemiş bir sayım var: {$active->number}.");
            }

            $count = StockCount::create([
                'number' => $this->numbers->next('SC'),
                'warehouse_id' => $warehouse->id,
                'status' => 'open',
            ]);

            foreach (MaterialVariant::orderBy('sku')->get() as $variant) {
                $book = $variant->stock($warehouse);

                // Pasif ürün yalnızca depoda kalmışsa sayılır.
                if ($variant->is_active || $book !== 0) {
                    $count->items()->create(['material_variant_id' => $variant->id, 'book_quantity' => $book]);
                }
            }

            return $count;
        });
    }

    /**
     * @param  array  $quantities  [sayım kalemi id => sayılan miktar]
     */
    public function enter(StockCount $count, array $quantities): void
    {
        DB::transaction(function () use ($count, $quantities) {
            $count = $this->lock($count, ['open']);

            foreach ($count->items()->with('variant')->get() as $item) {
                // Boş bırakmak "0 saydım" demek değildir.
                if (! isset($quantities[$item->id]) || $quantities[$item->id] < 0) {
                    throw new DomainException("{$item->variant->sku} sayılmamış. Rafta yoksa 0 yaz.");
                }

                $item->update(['counted_quantity' => $quantities[$item->id]]);
            }

            $count->update(['status' => 'counted']);
        });
    }

    /** Farkları stoğa (701/702) ve muhasebeye (397/197) işler. */
    public function post(StockCount $count): void
    {
        DB::transaction(function () use ($count) {
            $count = $this->lock($count, ['counted']);
            $items = $count->items()->get();

            foreach ($items as $item) {
                $variant = MaterialVariant::lockForUpdate()->findOrFail($item->material_variant_id);

                // Sayım sürerken mal girip çıktıysa fark yanlış olur.
                if ($variant->stock($count->warehouse) !== $item->book_quantity) {
                    throw new DomainException("{$variant->sku} sayım sırasında hareket görmüş. Sayımı iptal edip yeniden say.");
                }

                $item->update(['unit_cost' => $variant->valuationCost()]);
            }

            $this->move($count, '701', $items->filter(fn ($item) => $item->difference() > 0), debit: '153', credit: '397');
            $this->move($count, '702', $items->filter(fn ($item) => $item->difference() < 0), debit: '197', credit: '153');

            $count->update(['status' => 'posted']);
        });
    }

    public function cancel(StockCount $count): void
    {
        DB::transaction(fn () => $this->lock($count, ['open', 'counted'])->update(['status' => 'cancelled']));
    }

    private function lock(StockCount $count, array $allowed): StockCount
    {
        $count = StockCount::lockForUpdate()->findOrFail($count->id);

        if (! in_array($count->status, $allowed, true)) {
            throw new DomainException('Sayımın durumu bu işleme uygun değil.');
        }

        return $count;
    }

    private function move(StockCount $count, string $movementType, Collection $items, string $debit, string $credit): void
    {
        if ($items->isEmpty()) {
            return;
        }

        $document = MaterialDocument::create([
            'number' => $this->numbers->next('MD'),
            'movement_type' => $movementType,
            'posting_date' => today(),
            'stock_count_id' => $count->id,
        ]);

        $value = 0;

        foreach ($items as $item) {
            $document->items()->create([
                'material_variant_id' => $item->material_variant_id,
                'warehouse_id' => $count->warehouse_id,
                'quantity' => $item->difference(),
                'unit_cost' => $item->cost(),
            ]);

            $value += abs($item->difference()) * $item->cost();
        }

        if ($value > 0) {
            $this->accounting->post("Sayım farkı {$count->number}", $document, [
                ['account' => $debit, 'debit' => $value],
                ['account' => $credit, 'credit' => $value],
            ]);
        }
    }
}
