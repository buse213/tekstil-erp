<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\CashSession;
use App\Models\MaterialVariant;
use App\Models\PosSale;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CashRegisterService;
use App\Services\TransferService;
use Database\Seeders\PurchaseDemoSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashRegisterTest extends TestCase
{
    use RefreshDatabase;

    private MaterialVariant $variant;

    private Warehouse $store;

    private User $cashier;

    private CashRegisterService $service;

    // Her test: Manisa Mağaza'da 20 tişört (maliyet 120, etiket 329,89) ile başlar.
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->seed(PurchaseDemoSeeder::class);

        $this->variant = MaterialVariant::where('sku', 'TSH-001-M-SYH')->firstOrFail();
        $this->store = Warehouse::where('code', 'MGZ1')->firstOrFail();
        $this->cashier = User::where('email', 'cashier@mini-erp.test')->firstOrFail();
        $this->service = app(CashRegisterService::class);

        $transfers = app(TransferService::class);
        $transfers->receive($transfers->ship(Warehouse::main(), $this->store, [
            ['material_variant_id' => $this->variant->id, 'quantity' => 20],
        ]));
    }

    private function open(): CashSession
    {
        return $this->service->open($this->store, $this->cashier, 500);
    }

    private function sell(CashSession $session, int $quantity, string $method = 'cash'): PosSale
    {
        return $this->service->sell($session, [['material_variant_id' => $this->variant->id, 'quantity' => $quantity]], $method);
    }

    private function balance(string $code): float
    {
        return Account::where('code', $code)->firstOrFail()->balance();
    }

    public function test_nakit_satis_stok_gelir_ve_maliyet_yazar(): void
    {
        $sale = $this->sell($this->open(), 2);

        $this->assertSame('659.78', $sale->gross_amount);
        $this->assertSame(18, $this->variant->stock($this->store));
        $this->assertSame(40, $this->variant->stock(Warehouse::main()));
        $this->assertSame(1159.78, $this->balance('100')); // 500 bozuk para + 659,78
        $this->assertSame(-599.8, $this->balance('600'));
        $this->assertSame(-59.98, $this->balance('391'));
        $this->assertSame(240.0, $this->balance('621'));
        $this->assertSame($this->variant->stockValue(), $this->balance('153'));
    }

    public function test_kart_satisi_cekmeceye_girmez(): void
    {
        $session = $this->open();
        $this->sell($session, 1, 'card');

        $this->assertSame(500.0, $session->calculateExpectedCash());
        $this->assertSame(500.0, $this->balance('100'));
        $this->assertSame(329.89, $this->balance('108'));
    }

    public function test_kasa_acigi_197ye_yazilir_ve_kasa_bosalir(): void
    {
        $session = $this->open();
        $this->sell($session, 2);
        $closed = $this->service->close($session, $this->cashier, 1109.78);

        $this->assertSame(-50.0, $closed->difference());
        $this->assertSame(50.0, $this->balance('197'));
        $this->assertSame(0.0, $this->balance('100'));
        $this->assertSame(609.78, $this->balance('102')); // -500 + 1.109,78
    }

    public function test_kasa_fazlasi_397ye_yazilir(): void
    {
        $session = $this->open();
        $this->service->close($session, $this->cashier, 510);

        $this->assertSame(-10.0, $this->balance('397'));
        $this->assertSame(0.0, $this->balance('100'));
    }

    public function test_magazada_olmayan_mal_satilamaz(): void
    {
        $session = $this->open();

        try {
            $this->sell($session, 21); // merkezde 40 daha var ama mağazada 20
            $this->fail('Mağaza stoğundan fazla satıldı.');
        } catch (DomainException) {
            $this->assertSame(0, PosSale::count());
            $this->assertSame(0.0, $this->balance('600'));
        }
    }

    public function test_kapali_kasada_satis_yapilamaz(): void
    {
        $session = $this->open();
        $this->service->close($session, $this->cashier, 500);

        $this->expectException(DomainException::class);
        $this->sell($session, 1);
    }

    public function test_ayni_magazada_iki_kasa_acilamaz(): void
    {
        $this->open();

        $this->expectException(DomainException::class);
        $this->open();
    }

    public function test_kasa_ekranlari_ve_yetki(): void
    {
        $this->actingAs(User::where('email', 'warehouse@mini-erp.test')->firstOrFail());
        $this->get('/kasalar')->assertForbidden();

        $this->actingAs($this->cashier);
        $this->get('/kasalar')->assertOk();
        $this->post('/kasalar', ['warehouse_id' => $this->store->id, 'opening_float' => 500])->assertSessionHasNoErrors();

        $session = CashSession::firstOrFail();
        $this->post(route('registers.sell', $session), [
            'payment_method' => 'cash',
            'quantities' => [$this->variant->id => 2],
        ])->assertSessionHasNoErrors();

        $this->get(route('registers.show', $session))->assertOk()->assertSee('659,78')->assertDontSee('Olması gereken nakit');
        $this->post(route('registers.close', $session), ['counted_cash' => 1109.78])->assertSessionHasNoErrors();
        $this->get(route('registers.show', $session))->assertOk()->assertSee('-50,00');

        $this->actingAs(User::where('email', 'accounting@mini-erp.test')->firstOrFail());
        $this->get(route('registers.show', $session))->assertOk();
        $this->get('/')->assertOk()->assertSee('251 Mağaza satışı');
    }
}
