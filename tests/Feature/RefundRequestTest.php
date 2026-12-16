<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\CashSession;
use App\Models\MaterialVariant;
use App\Models\PosSale;
use App\Models\RefundRequest;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CashRegisterService;
use App\Services\RefundRequestService;
use App\Services\TransferService;
use Database\Seeders\PurchaseDemoSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RefundRequestTest extends TestCase
{
    use RefreshDatabase;

    private MaterialVariant $variant;

    private CashSession $session;

    private PosSale $sale;

    private RefundRequestService $service;

    // Her test: 500 TL ile açılmış kasa ve 2 adetlik nakit satış (659,78) ile başlar.
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->seed(PurchaseDemoSeeder::class);

        $this->variant = MaterialVariant::where('sku', 'TSH-001-M-SYH')->firstOrFail();
        $store = Warehouse::where('code', 'MGZ1')->firstOrFail();
        $transfers = app(TransferService::class);
        $transfers->receive($transfers->ship(Warehouse::main(), $store, [
            ['material_variant_id' => $this->variant->id, 'quantity' => 10],
        ]));

        $registers = app(CashRegisterService::class);
        $this->session = $registers->open($store, $this->user('cashier'), 500);
        $this->sale = $registers->sell($this->session, [['material_variant_id' => $this->variant->id, 'quantity' => 2]], 'cash');
        $this->service = app(RefundRequestService::class);
    }

    private function user(string $role): User
    {
        return User::where('email', "$role@mini-erp.test")->firstOrFail();
    }

    private function ask(int $quantity = 1, string $role = 'cashier'): RefundRequest
    {
        return $this->service->request($this->session, $this->sale, [$this->variant->id => $quantity], 'Beden olmadı', $this->user($role));
    }

    private function assertNothingRefunded(): void
    {
        $this->assertSame(8, $this->variant->stock($this->session->warehouse));
        $this->assertSame(1159.78, $this->session->calculateExpectedCash());
        $this->assertSame(0.0, Account::where('code', '610')->firstOrFail()->balance());
    }

    public function test_istek_para_ve_mal_hareketi_yaratmaz(): void
    {
        $this->ask();

        $this->assertNothingRefunded();
    }

    public function test_mudur_onaylayinca_iade_gerceklesir(): void
    {
        $request = $this->ask();
        $return = $this->service->approve($request, $this->user('manager'));

        $this->assertSame(9, $this->variant->stock($this->session->warehouse));
        $this->assertSame(829.89, $this->session->calculateExpectedCash());
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame($return->id, $request->fresh()->return_sale_id);

        $this->expectException(DomainException::class);
        $this->service->approve($request, $this->user('manager')); // ikinci kez onaylanamaz
    }

    public function test_kimse_kendi_istegini_onaylayamaz(): void
    {
        $request = $this->ask(role: 'admin'); // yöneticinin onay yetkisi var ama istek kendisinin

        try {
            $this->service->approve($request, $this->user('admin'));
            $this->fail('Kendi isteğini onayladı.');
        } catch (DomainException) {
            $this->assertNothingRefunded();
            $this->assertSame('pending', $request->fresh()->status);
        }
    }

    public function test_red_hicbir_seyi_degistirmez_ve_yeniden_istenebilir(): void
    {
        $this->service->reject($this->ask(), $this->user('manager'));
        $this->assertNothingRefunded();

        $this->assertSame('pending', $this->ask()->status);

        $this->expectException(DomainException::class);
        $this->ask(); // aynı fiş için ikinci bekleyen istek olmaz
    }

    public function test_bekleyen_istek_varken_kasa_kapanmaz(): void
    {
        $request = $this->ask();
        $close = fn () => app(CashRegisterService::class)->close($this->session, $this->user('cashier'), 1159.78);

        try {
            $close();
            $this->fail('Bekleyen iade varken kasa kapandı.');
        } catch (DomainException) {
            $this->assertSame('open', $this->session->fresh()->status);
        }

        $this->service->reject($request, $this->user('manager'));
        $this->assertSame('closed', $close()->status);
    }

    public function test_ekran_ve_yetki(): void
    {
        $this->actingAs($this->user('cashier'));
        $data = ['quantities' => [$this->variant->id => 1]];
        $this->post(route('registers.refund', [$this->session, $this->sale]), $data)->assertSessionHasErrors('reason');
        $this->post(route('registers.refund', [$this->session, $this->sale]), [...$data, 'reason' => 'Beden olmadı'])->assertSessionHasNoErrors();

        $request = RefundRequest::firstOrFail();
        $this->get('/iade-istekleri')->assertOk()->assertSee('Başkası onaylamalı')->assertDontSee('Onayla</button>', false);
        $this->post(route('refund-requests.approve', $request))->assertForbidden();

        $this->actingAs($this->user('manager'));
        $this->get('/iade-istekleri')->assertOk()->assertSee('329,89')->assertSee('Onayla</button>', false);
        $this->post(route('refund-requests.approve', $request))->assertSessionHasNoErrors();
        $this->get(route('registers.show', $this->session))->assertOk()->assertSee('-329,89');

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->user('manager')->id,
            'description' => "İade isteği {$request->number}: onaylandı",
        ]);
    }
}
