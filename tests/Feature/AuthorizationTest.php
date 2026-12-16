<?php

namespace Tests\Feature;

use App\Models\MaterialVariant;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\PurchaseDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private PurchaseOrder $order;

    private int $itemId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->seed(PurchaseDemoSeeder::class); // 100 sipariş, 60 gelmiş, 60 faturalanmış

        $this->order = PurchaseOrder::firstOrFail();
        $this->itemId = $this->order->items()->firstOrFail()->id;
    }

    private function loginAs(string $role): void
    {
        $this->actingAs(User::where('email', "$role@mini-erp.test")->firstOrFail());
    }

    public function test_giris_yapmayan_iceri_giremez(): void
    {
        foreach (['/', '/stok', '/muhasebe', '/siparisler', '/satislar'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    public function test_giris_ve_cikis(): void
    {
        $this->get('/giris')->assertOk();

        $this->post('/giris', ['email' => 'admin@mini-erp.test', 'password' => 'yanlis'])->assertSessionHasErrors();
        $this->assertGuest();

        $this->post('/giris', ['email' => 'admin@mini-erp.test', 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticated();

        $this->post('/cikis')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_cok_denemede_giris_kilitlenir(): void
    {
        foreach (range(1, 5) as $ignored) {
            $this->post('/giris', ['email' => 'admin@mini-erp.test', 'password' => 'yanlis']);
        }

        $this->post('/giris', ['email' => 'admin@mini-erp.test', 'password' => 'password'])->assertTooManyRequests();

        // Kilit o hesaba özel: başka kullanıcı girebilir.
        $this->post('/giris', ['email' => 'sales@mini-erp.test', 'password' => 'password'])->assertRedirect('/');
    }

    public function test_depocu_mal_alir_ama_fatura_giremez(): void
    {
        $this->loginAs('warehouse');

        $this->post(route('orders.receive', $this->order), ['warehouse_id' => Warehouse::main()->id, 'quantities' => [$this->itemId => 40]])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertSame(100, MaterialVariant::where('sku', 'TSH-001-M-SYH')->firstOrFail()->stock());

        $this->post(route('orders.invoice', $this->order), [])->assertForbidden();
        $this->get('/muhasebe')->assertForbidden();
        $this->get('/siparisler/yeni')->assertForbidden();
        $this->get('/')->assertOk()->assertDontSee('Brüt kâr');
    }

    public function test_muhasebeci_fatura_girer_ama_mal_alamaz(): void
    {
        $this->loginAs('accounting');

        $this->get('/muhasebe')->assertOk();
        $this->get(route('orders.show', $this->order))
            ->assertOk()
            ->assertSee('Faturayı kaydet')
            ->assertDontSee('Mal girişini kaydet');
        $this->post(route('orders.receive', $this->order), ['warehouse_id' => Warehouse::main()->id, 'quantities' => [$this->itemId => 40]])->assertForbidden();
    }

    public function test_rolu_olmayan_islem_yapamaz(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/')->assertOk();
        $this->get('/siparisler/yeni')->assertForbidden();
        $this->get('/satislar/yeni')->assertForbidden();
    }
}
