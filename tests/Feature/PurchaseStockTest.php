<?php

namespace Tests\Feature;

use App\Models\MaterialDocument;
use App\Models\MaterialVariant;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Services\GoodsReceiptService;
use App\Services\PurchaseOrderService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseStockTest extends TestCase
{
    use RefreshDatabase;

    private MaterialVariant $variant;

    private PurchaseOrder $order;

    private GoodsReceiptService $receipts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->variant = MaterialVariant::where('sku', 'TSH-001-M-SYH')->firstOrFail();
        $this->receipts = app(GoodsReceiptService::class);
        $this->order = app(PurchaseOrderService::class)->create(
            Partner::where('code', 'BP-001')->firstOrFail(),
            [['material_variant_id' => $this->variant->id, 'quantity' => 100, 'unit_price' => 120]],
        );
    }

    private function receive(int $quantity): MaterialDocument
    {
        return $this->receipts->post($this->order, [$this->order->items()->first()->id => $quantity]);
    }

    public function test_siparis_stogu_degistirmez(): void
    {
        $this->assertSame(0, $this->variant->stock());
        $this->assertSame('open', $this->order->fresh()->status);
    }

    public function test_parcali_mal_girisi_siparisi_tamamlar(): void
    {
        $this->receive(60);
        $this->assertSame(60, $this->variant->stock());
        $this->assertSame('partial', $this->order->fresh()->status);

        $this->receive(40);
        $this->assertSame(100, $this->variant->stock());
        $this->assertSame('completed', $this->order->fresh()->status);
    }

    public function test_fazla_giris_hicbir_iz_birakmaz(): void
    {
        try {
            $this->receive(101);
            $this->fail('Fazla miktar kabul edildi.');
        } catch (DomainException) {
            $this->assertSame(0, $this->variant->stock());
            $this->assertSame(0, MaterialDocument::count());
        }
    }

    public function test_ters_kayit_stogu_geri_alir(): void
    {
        $document = $this->receive(60);
        $this->receipts->reverse($document);

        $this->assertSame(0, $this->variant->stock());
        $this->assertSame(2, MaterialDocument::count());
        $this->assertSame('open', $this->order->fresh()->status);

        $this->expectException(DomainException::class);
        $this->receipts->reverse($document);
    }

    public function test_belge_silinemez(): void
    {
        $document = $this->receive(10);

        $this->expectException(DomainException::class);
        $document->delete();
    }

    public function test_satici_olmayana_siparis_acilamaz(): void
    {
        $this->expectException(DomainException::class);

        app(PurchaseOrderService::class)->create(
            Partner::where('code', 'BP-002')->firstOrFail(),
            [['material_variant_id' => $this->variant->id, 'quantity' => 1, 'unit_price' => 1]],
        );
    }
}
