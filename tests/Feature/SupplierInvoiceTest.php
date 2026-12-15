<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\MaterialDocument;
use App\Models\MaterialVariant;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\SupplierInvoice;
use App\Services\GoodsReceiptService;
use App\Services\PurchaseOrderService;
use App\Services\SupplierInvoiceService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private PurchaseOrder $order;

    private MaterialDocument $receipt;

    private int $itemId;

    // Her test: 100 adet sipariş, 60 adet mal girişi ile başlar.
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $variant = MaterialVariant::where('sku', 'TSH-001-M-SYH')->firstOrFail();
        $this->order = app(PurchaseOrderService::class)->create(
            Partner::where('code', 'BP-001')->firstOrFail(),
            [['material_variant_id' => $variant->id, 'quantity' => 100, 'unit_price' => 120]],
        );
        $this->itemId = $this->order->items()->firstOrFail()->id;
        $this->receipt = app(GoodsReceiptService::class)->post($this->order, [$this->itemId => 60]);
    }

    private function invoice(int $quantity, float $price = 120, string $number = 'FTR-1'): SupplierInvoice
    {
        return app(SupplierInvoiceService::class)->post(
            $this->order,
            $number,
            [$this->itemId => ['quantity' => $quantity, 'unit_price' => $price]],
        );
    }

    private function balance(string $code): float
    {
        return Account::where('code', $code)->firstOrFail()->balance();
    }

    public function test_fatura_ara_hesabi_kapatir(): void
    {
        $this->invoice(60);

        $this->assertSame(0.0, $this->balance('329.01'));
        $this->assertSame(720.0, $this->balance('191'));
        $this->assertSame(-7920.0, $this->balance('320'));
    }

    public function test_gelmeyen_mal_faturalanamaz(): void
    {
        $this->expectException(DomainException::class);
        $this->invoice(61);
    }

    public function test_fiyat_siparisle_ayni_olmali(): void
    {
        $this->expectException(DomainException::class);
        $this->invoice(60, 125);
    }

    public function test_ayni_fatura_iki_kez_girilemez(): void
    {
        $this->invoice(20);

        $this->expectException(DomainException::class);
        $this->invoice(20);
    }

    public function test_faturali_mal_girisi_iptal_edilemez(): void
    {
        $this->invoice(60);

        $this->expectException(DomainException::class);
        app(GoodsReceiptService::class)->reverse($this->receipt);
    }
}
