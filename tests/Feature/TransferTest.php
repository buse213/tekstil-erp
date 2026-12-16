<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\MaterialVariant;
use App\Models\Partner;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DeliveryService;
use App\Services\SalesOrderService;
use App\Services\TransferService;
use Database\Seeders\PurchaseDemoSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransferTest extends TestCase
{
    use RefreshDatabase;

    private MaterialVariant $variant;

    private Warehouse $main;

    private Warehouse $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->seed(PurchaseDemoSeeder::class); // merkezde 60 adet, maliyet 120

        $this->variant = MaterialVariant::where('sku', 'TSH-001-M-SYH')->firstOrFail();
        $this->main = Warehouse::main();
        $this->store = Warehouse::where('code', 'MGZ1')->firstOrFail();
    }

    private function ship(int $quantity): StockTransfer
    {
        return app(TransferService::class)->ship($this->main, $this->store, [
            ['material_variant_id' => $this->variant->id, 'quantity' => $quantity],
        ]);
    }

    /** [merkez, mağaza, yolda, toplam] */
    private function assertStock(int $main, int $store, int $transit, int $total): void
    {
        $this->assertSame([$main, $store, $transit, $total], [
            $this->variant->stock($this->main),
            $this->variant->stock($this->store),
            $this->variant->stock(Warehouse::transit()),
            $this->variant->stock(),
        ]);
    }

    public function test_gonderilen_mal_once_yolda_sonra_magazada(): void
    {
        $transfer = $this->ship(20);
        $this->assertStock(40, 0, 20, 60);

        app(TransferService::class)->receive($transfer);
        $this->assertStock(40, 20, 0, 60);
        $this->assertSame('received', $transfer->fresh()->status);
    }

    public function test_transfer_muhasebeyi_degistirmez(): void
    {
        $entries = JournalEntry::count();
        app(TransferService::class)->receive($this->ship(20));

        $this->assertSame($entries, JournalEntry::count());
        $this->assertSame(7200.0, $this->variant->stockValue());
        $this->assertSame(7200.0, Account::where('code', '153')->firstOrFail()->balance());
    }

    public function test_depodakinden_fazla_gonderilemez(): void
    {
        try {
            app(TransferService::class)->ship($this->main, $this->store, [
                ['material_variant_id' => $this->variant->id, 'quantity' => 40],
                ['material_variant_id' => $this->variant->id, 'quantity' => 21],
            ]);
            $this->fail('Depodakinden fazla gönderildi.');
        } catch (DomainException) {
            $this->assertStock(60, 0, 0, 60);
            $this->assertSame(0, StockTransfer::count());
        }
    }

    public function test_iptal_mali_geri_getirir_ve_iki_kez_islenemez(): void
    {
        $transfer = $this->ship(20);
        app(TransferService::class)->cancel($transfer);
        $this->assertStock(60, 0, 0, 60);

        $this->expectException(DomainException::class);
        app(TransferService::class)->receive($transfer);
    }

    public function test_baska_depodaki_mal_satilamaz(): void
    {
        $order = app(SalesOrderService::class)->create(Partner::where('code', 'BP-002')->firstOrFail(), [
            ['material_variant_id' => $this->variant->id, 'quantity' => 10, 'unit_price' => 299.90],
        ]);
        $quantities = [$order->items()->firstOrFail()->id => 10];

        try {
            app(DeliveryService::class)->post($order, $quantities, $this->store); // 60 adet var ama merkezde
            $this->fail('Mağazada olmayan mal sevk edildi.');
        } catch (DomainException) {
            $this->assertStock(60, 0, 0, 60);
        }

        app(TransferService::class)->receive($this->ship(20));
        app(DeliveryService::class)->post($order, $quantities, $this->store);
        $this->assertStock(40, 10, 0, 50);
    }

    public function test_transfer_ekranlari_ve_yetki(): void
    {
        $data = [
            'from_warehouse_id' => $this->main->id,
            'to_warehouse_id' => $this->store->id,
            'items' => [['material_variant_id' => $this->variant->id, 'quantity' => 20]],
        ];

        $this->actingAs(User::where('email', 'sales@mini-erp.test')->firstOrFail());
        $this->post('/transferler', $data)->assertForbidden();

        $this->actingAs(User::where('email', 'warehouse@mini-erp.test')->firstOrFail());
        $this->get('/transferler/yeni')->assertOk();
        $this->post('/transferler', $data)->assertSessionHasNoErrors();

        $transfer = StockTransfer::firstOrFail();
        $this->get('/transferler')->assertOk()->assertSee('Yolda');
        $this->get(route('transfers.show', $transfer))->assertOk()->assertSee('Teslim al');
        $this->post(route('transfers.receive', $transfer))->assertSessionHasNoErrors();
        $this->get('/stok')->assertOk()->assertSee('Manisa Mağaza');
        $this->get('/')->assertOk()->assertSee('305 Depo girişi');
    }
}
