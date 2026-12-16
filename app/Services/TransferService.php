<?php

namespace App\Services;

use App\Models\MaterialDocument;
use App\Models\MaterialVariant;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * İki adımlı transfer: gönder (303) -> yolda -> teslim al (305).
 *
 * Mal şirketin içinde kaldığı için toplam stok ve stok değeri değişmez,
 * bu yüzden muhasebe kaydı da oluşmaz.
 */
class TransferService
{
    public function __construct(private NumberRangeService $numbers)
    {
    }

    /**
     * @param  array  $lines  [['material_variant_id' => 1, 'quantity' => 20], ...]
     */
    public function ship(Warehouse $from, Warehouse $to, array $lines): StockTransfer
    {
        if ($from->is($to)) {
            throw new DomainException('Gönderen ve alan depo aynı olamaz.');
        }

        if ($from->type === 'transit' || $to->type === 'transit') {
            throw new DomainException('Yoldaki stok depo olarak seçilemez.');
        }

        if ($lines === []) {
            throw new DomainException('Transfer en az bir kalem içermeli.');
        }

        return DB::transaction(function () use ($from, $to, $lines) {
            $transfer = StockTransfer::create([
                'number' => $this->numbers->next('TR'),
                'from_warehouse_id' => $from->id,
                'to_warehouse_id' => $to->id,
                'status' => 'in_transit',
            ]);

            foreach ($lines as $line) {
                $variant = MaterialVariant::lockForUpdate()->findOrFail($line['material_variant_id']);
                $quantity = (int) $line['quantity'];

                // Aynı ürün iki satırda olabilir: önceki satırları da say.
                $reserved = (int) $transfer->items()->where('material_variant_id', $variant->id)->sum('quantity');
                $available = $variant->stock($from) - $reserved;

                if ($quantity <= 0 || $quantity > $available) {
                    throw new DomainException("{$variant->sku}: {$from->name} stoğu yetersiz. Mevcut: $available.");
                }

                $transfer->items()->create([
                    'material_variant_id' => $variant->id,
                    'quantity' => $quantity,
                    'unit_cost' => $variant->averageCost(),
                ]);
            }

            $this->move($transfer, '303', $from, Warehouse::transit());

            return $transfer;
        });
    }

    public function receive(StockTransfer $transfer): MaterialDocument
    {
        return $this->finish($transfer, '305', 'received');
    }

    /** Yoldaki malı gönderen depoya geri alır (304: 303'ün ters kaydı). */
    public function cancel(StockTransfer $transfer): MaterialDocument
    {
        return $this->finish($transfer, '304', 'cancelled');
    }

    private function finish(StockTransfer $transfer, string $movementType, string $status): MaterialDocument
    {
        return DB::transaction(function () use ($transfer, $movementType, $status) {
            $transfer = StockTransfer::lockForUpdate()->findOrFail($transfer->id);

            if ($transfer->status !== 'in_transit') {
                throw new DomainException('Bu transfer artık yolda değil.');
            }

            $target = $status === 'received' ? $transfer->to : $transfer->from;
            $document = $this->move($transfer, $movementType, Warehouse::transit(), $target);

            $transfer->update(['status' => $status]);

            return $document;
        });
    }

    // Her kalem iki satır yazar: bir yerden eksi, diğer yere artı. Toplam hep sıfırdır.
    private function move(StockTransfer $transfer, string $movementType, Warehouse $from, Warehouse $to): MaterialDocument
    {
        $reversed = $movementType === '304'
            ? $transfer->documents()->where('movement_type', '303')->firstOrFail()
            : null;

        $document = MaterialDocument::create([
            'number' => $this->numbers->next('MD'),
            'movement_type' => $movementType,
            'posting_date' => today(),
            'stock_transfer_id' => $transfer->id,
            'reversed_document_id' => $reversed?->id,
        ]);

        foreach ($transfer->items()->get() as $item) {
            foreach ([[$from, -$item->quantity], [$to, $item->quantity]] as [$warehouse, $quantity]) {
                $document->items()->create([
                    'material_variant_id' => $item->material_variant_id,
                    'warehouse_id' => $warehouse->id,
                    'quantity' => $quantity,
                    'unit_cost' => $item->unit_cost,
                ]);
            }
        }

        return $document;
    }
}
