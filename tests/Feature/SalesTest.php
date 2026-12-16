<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\MaterialVariant;
use App\Models\Partner;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CustomerInvoiceService;
use App\Services\DeliveryService;
use App\Services\GoodsReceiptService;
use App\Services\PurchaseOrderService;
use App\Services\SalesOrderService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesTest extends TestCase
{
    use RefreshDatabase;

    private MaterialVariant $variant;

    // Her test: 60 adet 120 TL'den + 40 adet 130 TL'den alımla başlar. Ortalama maliyet 124 TL.
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->variant = MaterialVariant::where('sku', 'TSH-001-M-SYH')->firstOrFail();
        $this->buy(60, 120);
        $this->buy(40, 130);
    }

    private function buy(int $quantity, float $price): void
    {
        $order = app(PurchaseOrderService::class)->create(
            Partner::where('code', 'BP-001')->firstOrFail(),
            [['material_variant_id' => $this->variant->id, 'quantity' => $quantity, 'unit_price' => $price]],
        );

        app(GoodsReceiptService::class)->post($order, [$order->items()->firstOrFail()->id => $quantity]);
    }

    private function sell(int $quantity, string $customer = 'BP-002'): SalesOrder
    {
        return app(SalesOrderService::class)->create(
            Partner::where('code', $customer)->firstOrFail(),
            [['material_variant_id' => $this->variant->id, 'quantity' => $quantity, 'unit_price' => 299.90]],
        );
    }

    private function deliver(SalesOrder $order, int $quantity)
    {
        return app(DeliveryService::class)->post($order, [$order->items()->firstOrFail()->id => $quantity]);
    }

    private function balance(string $code): float
    {
        return Account::where('code', $code)->firstOrFail()->balance();
    }

    public function test_ortalama_maliyet(): void
    {
        $this->assertSame(124.0, $this->variant->averageCost());
        $this->assertSame(12400.0, $this->variant->stockValue());
    }

    public function test_sevkiyat_stogu_ve_maliyeti_yazar(): void
    {
        $order = $this->sell(50);
        $this->deliver($order, 50);

        $this->assertSame(50, $this->variant->stock());
        $this->assertSame(6200.0, $this->balance('621'));
        $this->assertSame($this->variant->stockValue(), $this->balance('153'));
        $this->assertSame('completed', $order->fresh()->status);
    }

    public function test_fatura_gelir_ve_kdv_yazar(): void
    {
        $order = $this->sell(50);
        $this->deliver($order, 50);
        app(CustomerInvoiceService::class)->post($order);

        $this->assertSame(16494.5, $this->balance('120'));
        $this->assertSame(-14995.0, $this->balance('600'));
        $this->assertSame(-1499.5, $this->balance('391'));
    }

    public function test_stoktan_fazla_satilamaz(): void
    {
        $order = $this->sell(150);

        try {
            $this->deliver($order, 101);
            $this->fail('Stoktan fazla sevk edildi.');
        } catch (DomainException) {
            $this->assertSame(100, $this->variant->stock());
            $this->assertSame(0.0, $this->balance('621'));
        }
    }

    public function test_sevkiyatsiz_fatura_kesilemez(): void
    {
        $order = $this->sell(50);

        $this->expectException(DomainException::class);
        app(CustomerInvoiceService::class)->post($order);
    }

    public function test_sevkiyat_iptali_stogu_geri_getirir(): void
    {
        $order = $this->sell(50);
        $document = $this->deliver($order, 50);
        app(DeliveryService::class)->reverse($document);

        $this->assertSame(100, $this->variant->stock());
        $this->assertSame(0.0, $this->balance('621'));
        $this->assertSame('open', $order->fresh()->status);
    }

    public function test_faturali_sevkiyat_iptal_edilemez(): void
    {
        $order = $this->sell(50);
        $document = $this->deliver($order, 50);
        app(CustomerInvoiceService::class)->post($order);

        $this->expectException(DomainException::class);
        app(DeliveryService::class)->reverse($document);
    }

    public function test_musteri_olmayana_satilamaz(): void
    {
        $this->expectException(DomainException::class);
        $this->sell(1, 'BP-001');
    }

    public function test_satis_ekranlari(): void
    {
        $this->actingAs(User::where('email', 'admin@mini-erp.test')->firstOrFail());

        $this->post('/satislar', [
            'partner_id' => Partner::where('code', 'BP-002')->firstOrFail()->id,
            'items' => [['material_variant_id' => $this->variant->id, 'quantity' => 50, 'unit_price' => 299.90]],
        ])->assertSessionHasNoErrors();

        $order = SalesOrder::firstOrFail();
        $itemId = $order->items()->firstOrFail()->id;

        $this->post(route('sales.deliver', $order), ['warehouse_id' => Warehouse::main()->id, 'quantities' => [$itemId => 50]])->assertSessionHasNoErrors();
        $this->post(route('sales.invoice', $order))->assertSessionHasNoErrors();

        foreach (['/satislar', '/satislar/yeni', '/stok', '/muhasebe'] as $url) {
            $this->get($url)->assertOk();
        }

        $this->get(route('sales.show', $order))->assertOk()->assertSee('16.494,50');
        $this->get('/')->assertOk()->assertSee('8.795,00'); // 14.995 - 6.200
    }
}
