<?php

namespace Tests\Feature;

use App\Models\MaterialVariant;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use Database\Seeders\PurchaseDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScreenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_butun_ekranlar_acilir(): void
    {
        $this->seed(PurchaseDemoSeeder::class);

        foreach (['/', '/stok', '/muhasebe', '/siparisler', '/siparisler/yeni'] as $url) {
            $this->get($url)->assertOk();
        }

        $this->get(route('orders.show', PurchaseOrder::firstOrFail()))->assertOk();
    }

    public function test_ekrandan_siparis_ve_mal_girisi(): void
    {
        $variant = MaterialVariant::where('sku', 'TSH-001-M-SYH')->firstOrFail();

        $this->post('/siparisler', [
            'partner_id' => Partner::where('code', 'BP-001')->firstOrFail()->id,
            'items' => [['material_variant_id' => $variant->id, 'quantity' => 50, 'unit_price' => 120]],
        ])->assertSessionHasNoErrors();

        $order = PurchaseOrder::firstOrFail();
        $url = route('orders.receive', $order);
        $itemId = $order->items()->firstOrFail()->id;

        $this->post($url, ['quantities' => [$itemId => 51]])->assertSessionHasErrors();
        $this->assertSame(0, $variant->stock());

        $this->post($url, ['quantities' => [$itemId => 50]])->assertSessionHasNoErrors();
        $this->assertSame(50, $variant->stock());
    }
}
