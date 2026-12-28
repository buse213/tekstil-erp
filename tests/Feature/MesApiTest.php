<?php

namespace Tests\Feature;

use App\Models\JournalEntry;
use App\Models\MaterialVariant;
use App\Models\ProductionOrder;
use App\Models\User;
use App\Services\ProductionOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MesApiTest extends TestCase
{
    use RefreshDatabase;

    private MaterialVariant $variant;

    private ProductionOrder $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['services.mes.token' => 'test-token']);

        $this->variant = MaterialVariant::where('sku', 'TSH-001-M-SYH')->firstOrFail();
        $this->order = app(ProductionOrderService::class)->create($this->variant, 100, 80, today()->addWeek());
    }

    private function complete(int $quantity)
    {
        return $this->withToken('test-token')
            ->postJson("/api/production-orders/{$this->order->number}/complete", ['quantity' => $quantity]);
    }

    public function test_token_is_required(): void
    {
        $this->getJson('/api/production-orders')->assertUnauthorized();
        $this->withToken('yanlis')->getJson('/api/production-orders')->assertUnauthorized();

        config(['services.mes.token' => null]);
        $this->withToken('')->getJson('/api/production-orders')->assertUnauthorized();
    }

    public function test_open_orders_are_listed(): void
    {
        $this->withToken('test-token')->getJson('/api/production-orders')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.number', $this->order->number)
            ->assertJsonPath('data.0.product_name', 'Basic Tişört M Siyah')
            ->assertJsonPath('data.0.quantity', 100);

        $this->complete(100)->assertOk();

        $this->withToken('test-token')->getJson('/api/production-orders')->assertJsonCount(0, 'data');
    }

    public function test_completed_order_goes_to_stock_and_accounting(): void
    {
        $this->complete(100)->assertOk()->assertJsonPath('completed_quantity', 100);

        $this->assertSame(100, $this->variant->stock());
        $this->assertSame(80.0, $this->variant->averageCost());

        $entry = JournalEntry::firstOrFail();
        $this->assertSame('8000.00', $entry->lines()->whereRelation('account', 'code', '153')->value('debit'));
        $this->assertSame('8000.00', $entry->lines()->whereRelation('account', 'code', '151')->value('credit'));
    }

    public function test_same_report_does_not_increase_stock_twice(): void
    {
        $this->complete(100)->assertOk();
        $this->complete(100)->assertOk();

        $this->assertSame(100, $this->variant->stock());
        $this->assertSame(1, JournalEntry::count());
    }

    public function test_more_than_ordered_is_rejected(): void
    {
        $this->complete(101)->assertUnprocessable();

        $this->assertSame(0, $this->variant->stock());
        $this->assertSame('open', $this->order->fresh()->status);
    }

    public function test_dashboard_opens_after_production_receipt(): void
    {
        $this->complete(100)->assertOk();

        $this->actingAs(User::where('email', 'admin@mini-erp.test')->firstOrFail())
            ->get('/')
            ->assertOk()
            ->assertSee('Mal girişi');
    }
}
