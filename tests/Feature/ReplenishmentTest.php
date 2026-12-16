<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\MaterialVariant;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ReplenishmentService;
use App\Services\TransferService;
use Database\Seeders\SalesHistorySeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReplenishmentTest extends TestCase
{
    use RefreshDatabase;

    private ReplenishmentService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->service = app(ReplenishmentService::class);
    }

    private function row(string $store, string $sku): array
    {
        return $this->service->suggestions()
            ->first(fn ($row) => $row['store']->code === $store && $row['variant']->sku === $sku);
    }

    public function test_yeni_haftalar_daha_agir_basar(): void
    {
        $this->assertSame(8.0, $this->service->forecast([10, 8, 6, 4])); // artan satış, ortalaması 7
        $this->assertSame(6.0, $this->service->forecast([4, 6, 8, 10])); // azalan satış, ortalaması 7
        $this->assertSame(5.0, $this->service->forecast([5, 5, 5, 5]));
    }

    public function test_yetmeyen_mal_oranli_paylasilir(): void
    {
        $this->assertSame([14, 3], $this->service->allocate([14, 3], 20));
        $this->assertSame([8, 2], $this->service->allocate([14, 3], 10));
        $this->assertSame([0, 0], $this->service->allocate([14, 3], 0));
    }

    public function test_satis_gecmisinden_oneri(): void
    {
        $this->seed(SalesHistorySeeder::class);

        $row = $this->row('MGZ1', 'TSH-001-M-SYH');
        $this->assertSame([10, 8, 6, 4], $row['weeks']);
        $this->assertSame([8.0, 16, 2, 14, 8], [$row['forecast'], $row['target'], $row['stock'], $row['need'], $row['suggested']]);

        $this->assertSame(2, $this->row('MGZ2', 'TSH-001-M-SYH')['suggested']); // merkezde 10 var, 17 gerekiyor
        $this->assertSame(8, $this->row('MGZ1', 'TSH-001-L-BYZ')['suggested']);
        $this->assertSame(10, $this->row('MGZ2', 'TSH-001-L-BYZ')['suggested']);
    }

    public function test_transfer_olusunca_oneri_tekrarlanmaz(): void
    {
        $this->seed(SalesHistorySeeder::class);
        $before = StockTransfer::count();

        $transfers = $this->service->createTransfers();
        $this->assertCount(2, $transfers);
        $this->assertSame(0, MaterialVariant::where('sku', 'TSH-001-M-SYH')->firstOrFail()->stock(Warehouse::main()));

        try {
            $this->service->createTransfers(); // mal yolda, yeniden gönderilmemeli
            $this->fail('Aynı mal iki kez önerildi.');
        } catch (DomainException) {
            $this->assertSame($before + 2, StockTransfer::count());
        }

        app(TransferService::class)->receive($transfers->first());
        $this->assertSame(10, $this->row('MGZ1', 'TSH-001-M-SYH')['stock']);
    }

    public function test_satis_gecmisi_muhasebeyle_tutarli_ve_tekrar_yuklenmez(): void
    {
        $this->seed(SalesHistorySeeder::class);
        $stockValue = round(MaterialVariant::all()->sum(fn ($variant) => $variant->stockValue()), 2);

        $this->assertSame($stockValue, Account::where('code', '153')->firstOrFail()->balance());
        $this->assertSame(0.0, round(Account::all()->sum(fn ($account) => $account->balance()), 2));

        $this->seed(SalesHistorySeeder::class);
        $this->assertSame([10, 8, 6, 4], $this->row('MGZ1', 'TSH-001-M-SYH')['weeks']);
    }

    public function test_ikmal_ekrani_ve_yetki(): void
    {
        $this->seed(SalesHistorySeeder::class);

        $this->actingAs(User::where('email', 'cashier@mini-erp.test')->firstOrFail());
        $this->get('/ikmal')->assertForbidden();

        $this->actingAs(User::where('email', 'warehouse@mini-erp.test')->firstOrFail());
        $this->get('/ikmal')->assertOk()->assertSee('4 · 6 · 8 · 10')->assertSee('gereken 14');
        $this->post('/ikmal')->assertRedirect(route('transfers.index'))->assertSessionHasNoErrors();
        $this->post('/ikmal')->assertSessionHasErrors();
    }
}
