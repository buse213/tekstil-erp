<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\MaterialVariant;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Services\CustomerInvoiceService;
use App\Services\DeliveryService;
use App\Services\PaymentService;
use App\Services\SalesOrderService;
use Database\Seeders\PurchaseDemoSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    private SupplierInvoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->seed(PurchaseDemoSeeder::class); // satıcıya 7.920 TL borç

        $this->invoice = SupplierInvoice::firstOrFail();
    }

    private function balance(string $code): float
    {
        return Account::where('code', $code)->firstOrFail()->balance();
    }

    public function test_odeme_borcu_kapatir(): void
    {
        app(PaymentService::class)->paySupplier($this->invoice, 7920);

        $this->assertSame(0.0, $this->invoice->openAmount());
        $this->assertSame(0.0, $this->balance('320'));
        $this->assertSame(-7920.0, $this->balance('102'));
    }

    public function test_parcali_odeme(): void
    {
        app(PaymentService::class)->paySupplier($this->invoice, 5000);

        $this->assertSame(2920.0, $this->invoice->openAmount());
        $this->assertSame(-2920.0, $this->balance('320'));
    }

    public function test_borctan_fazla_odenemez(): void
    {
        app(PaymentService::class)->paySupplier($this->invoice, 5000);
        $entries = JournalEntry::count();

        try {
            app(PaymentService::class)->paySupplier($this->invoice, 2920.01);
            $this->fail('Borçtan fazla ödendi.');
        } catch (DomainException) {
            $this->assertSame(1, Payment::count());
            $this->assertSame($entries, JournalEntry::count());
        }
    }

    public function test_tahsilat_alacagi_kapatir(): void
    {
        $order = app(SalesOrderService::class)->create(
            Partner::where('code', 'BP-002')->firstOrFail(),
            [[
                'material_variant_id' => MaterialVariant::where('sku', 'TSH-001-M-SYH')->firstOrFail()->id,
                'quantity' => 10,
                'unit_price' => 299.90,
            ]],
        );
        app(DeliveryService::class)->post($order, [$order->items()->firstOrFail()->id => 10]);
        $invoice = app(CustomerInvoiceService::class)->post($order);

        app(PaymentService::class)->collectFromCustomer($invoice, 3298.90);

        $this->assertSame(0.0, $invoice->openAmount());
        $this->assertSame(0.0, $this->balance('120'));
        $this->assertSame(3298.9, $this->balance('102'));
    }

    public function test_finansci_oder_muhasebeci_odeyemez(): void
    {
        $url = route('payments.pay', $this->invoice);

        $this->actingAs(User::where('email', 'accounting@mini-erp.test')->firstOrFail());
        $this->get('/odemeler')->assertForbidden();
        $this->post($url, ['amount' => 100])->assertForbidden();

        $this->actingAs(User::where('email', 'treasury@mini-erp.test')->firstOrFail());
        $this->get('/odemeler')->assertOk()->assertSee('7.920,00');
        $this->post($url, ['amount' => 100])->assertSessionHasNoErrors();
        $this->post($url, ['amount' => 9999])->assertSessionHasErrors();
        $this->get('/odemeler')->assertOk()->assertSee('7.820,00');
    }
}
