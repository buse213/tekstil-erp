<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\MaterialDocument;
use App\Models\MaterialVariant;
use App\Models\StockCount;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockCountService;
use App\Services\TransferService;
use Database\Seeders\PurchaseDemoSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockCountTest extends TestCase
{
    use RefreshDatabase;

    private MaterialVariant $variant;

    private StockCountService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->seed(PurchaseDemoSeeder::class); // merkezde 60 adet, maliyet 120

        $this->variant = MaterialVariant::where('sku', 'TSH-001-M-SYH')->firstOrFail();
        $this->service = app(StockCountService::class);
    }

    /** Siyah M tişört için verilen miktar, diğerleri için sistemdeki miktar. */
    private function quantities(StockCount $count, int $counted): array
    {
        return $count->items()->get()->mapWithKeys(fn ($item) => [
            $item->id => $item->material_variant_id === $this->variant->id ? $counted : $item->book_quantity,
        ])->all();
    }

    private function counted(int $quantity): StockCount
    {
        $count = $this->service->open(Warehouse::main());
        $this->service->enter($count, $this->quantities($count, $quantity));

        return $count->fresh();
    }

    private function balance(string $code): float
    {
        return Account::where('code', $code)->firstOrFail()->balance();
    }

    public function test_noksan_stogu_dusurur_ve_197ye_yazar(): void
    {
        $count = $this->counted(58);
        $this->assertSame(60, $this->variant->stock()); // onaydan önce stok değişmez

        $this->service->post($count);

        $this->assertSame(58, $this->variant->stock());
        $this->assertSame(240.0, $this->balance('197'));
        $this->assertSame(6960.0, $this->balance('153'));
        $this->assertSame($this->variant->stockValue(), $this->balance('153'));
    }

    public function test_fazla_stogu_artirir_ve_397ye_yazar(): void
    {
        $this->service->post($this->counted(61));

        $this->assertSame(61, $this->variant->stock());
        $this->assertSame(-120.0, $this->balance('397'));
        $this->assertSame(7320.0, $this->balance('153'));
    }

    public function test_fark_yoksa_belge_olusmaz(): void
    {
        $documents = MaterialDocument::count();
        $count = $this->counted(60);
        $this->service->post($count);

        $this->assertSame($documents, MaterialDocument::count());
        $this->assertSame('posted', $count->fresh()->status);
    }

    public function test_sayim_sirasinda_hareket_olduysa_islenmez(): void
    {
        $count = $this->counted(58);
        app(TransferService::class)->ship(Warehouse::main(), Warehouse::where('code', 'MGZ1')->firstOrFail(), [
            ['material_variant_id' => $this->variant->id, 'quantity' => 5],
        ]);

        try {
            $this->service->post($count);
            $this->fail('Hareket gören sayım işlendi.');
        } catch (DomainException) {
            $this->assertSame(0.0, $this->balance('197'));
            $this->assertSame('counted', $count->fresh()->status);
        }
    }

    public function test_eksik_sayim_kaydedilemez(): void
    {
        $count = $this->service->open(Warehouse::main());

        $this->expectException(DomainException::class);
        $this->service->enter($count, array_slice($this->quantities($count, 60), 1, null, true));
    }

    public function test_ayni_depoda_iki_sayim_acilamaz(): void
    {
        $this->service->open(Warehouse::main());

        $this->expectException(DomainException::class);
        $this->service->open(Warehouse::main());
    }

    public function test_sayan_onaylayamaz_ve_sistem_stogunu_gormez(): void
    {
        $this->actingAs(User::where('email', 'warehouse@mini-erp.test')->firstOrFail());
        $this->post('/sayimlar', ['warehouse_id' => Warehouse::main()->id])->assertSessionHasNoErrors();

        $count = StockCount::firstOrFail();
        $this->get(route('counts.show', $count))->assertOk()->assertDontSee('Sistemde</th>', false);
        $this->post(route('counts.enter', $count), ['quantities' => $this->quantities($count, 58)])->assertSessionHasNoErrors();
        $this->get(route('counts.show', $count))->assertOk()->assertDontSee('Farkları işle');
        $this->post(route('counts.post', $count))->assertForbidden();

        $this->actingAs(User::where('email', 'accounting@mini-erp.test')->firstOrFail());
        $this->get(route('counts.show', $count))->assertOk()->assertSee('-240,00');
        $this->post(route('counts.post', $count))->assertSessionHasNoErrors();
        $this->assertSame(58, $this->variant->stock());

        $this->get('/sayimlar')->assertOk()->assertSee('İşlendi');
        $this->get('/')->assertOk()->assertSee('702 Sayım noksanı');
    }
}
