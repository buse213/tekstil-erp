<?php

namespace Tests\Feature;

use App\Models\MaterialVariant;
use App\Models\ProductionOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function loginAs(string $role): void
    {
        $this->actingAs(User::where('email', "$role@mini-erp.test")->firstOrFail());
    }

    private function form(array $changes = []): array
    {
        return array_replace([
            'material_variant_id' => MaterialVariant::where('sku', 'TSH-001-M-SYH')->firstOrFail()->id,
            'quantity' => 100,
            'unit_cost' => 80,
            'due_date' => today()->addWeek()->toDateString(),
        ], $changes);
    }

    public function test_ekrandan_uretim_emri_acilir(): void
    {
        $this->loginAs('purchasing');

        $this->post('/uretim', $this->form())->assertSessionHasNoErrors()->assertRedirect('/uretim');

        $order = ProductionOrder::firstOrFail();
        $this->assertSame('open', $order->status);
        $this->get('/uretim')->assertOk()->assertSee($order->number)->assertSee('0 / 100');
    }

    public function test_hatali_bilgi_kabul_edilmez(): void
    {
        $this->loginAs('purchasing');

        $this->post('/uretim', $this->form(['quantity' => 0]))->assertSessionHasErrors('quantity');
        $this->post('/uretim', $this->form(['due_date' => today()->subDay()->toDateString()]))->assertSessionHasErrors('due_date');

        $this->assertSame(0, ProductionOrder::count());
    }

    public function test_yetkisi_olmayan_emir_acamaz(): void
    {
        $this->loginAs('cashier');

        $this->get('/uretim')->assertOk()->assertDontSee('Üretim emri aç');
        $this->post('/uretim', $this->form())->assertForbidden();
    }
}
