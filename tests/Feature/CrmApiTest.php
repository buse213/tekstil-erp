<?php

namespace Tests\Feature;

use App\Models\Partner;
use App\Models\SalesOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrmApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['services.crm.token' => 'test-token']);
    }

    private function payload(array $changes = []): array
    {
        return array_replace([
            'external_ref' => 'TKL-2026-0001',
            'customer' => ['name' => 'Yeni Müşteri', 'tax_number' => '4444444444', 'city' => 'Manisa'],
            'items' => [['sku' => 'TSH-001-M-SYH', 'quantity' => 50, 'unit_price' => 250]],
        ], $changes);
    }

    public function test_token_is_required(): void
    {
        $this->getJson('/api/products')->assertUnauthorized();
        $this->withToken('yanlis')->postJson('/api/sales-orders', $this->payload())->assertUnauthorized();

        config(['services.crm.token' => null]);
        $this->withToken('')->getJson('/api/products')->assertUnauthorized();
    }

    public function test_order_and_customer_are_created(): void
    {
        $number = $this->withToken('test-token')
            ->postJson('/api/sales-orders', $this->payload())
            ->assertCreated()
            ->json('number');

        $order = SalesOrder::where('number', $number)->firstOrFail();
        $this->assertSame('4444444444', $order->partner->tax_number);
        $this->assertSame(50, $order->items()->firstOrFail()->quantity);
    }

    public function test_same_quote_does_not_create_second_order(): void
    {
        $first = $this->withToken('test-token')->postJson('/api/sales-orders', $this->payload())->json('number');
        $second = $this->withToken('test-token')->postJson('/api/sales-orders', $this->payload())->assertOk()->json('number');

        $this->assertSame($first, $second);
        $this->assertSame(1, SalesOrder::count());
    }

    public function test_unknown_sku_is_rejected(): void
    {
        $this->withToken('test-token')
            ->postJson('/api/sales-orders', $this->payload([
                'items' => [['sku' => 'YOK', 'quantity' => 1, 'unit_price' => 10]],
            ]))
            ->assertUnprocessable();

        $this->assertSame(0, SalesOrder::count());
        $this->assertFalse(Partner::where('tax_number', '4444444444')->exists());
    }
}
