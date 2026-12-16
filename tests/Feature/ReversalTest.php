<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\CashSession;
use App\Models\CustomerInvoice;
use App\Models\MaterialDocument;
use App\Models\MaterialVariant;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\PosSale;
use App\Models\PurchaseOrder;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CashRegisterService;
use App\Services\CustomerInvoiceService;
use App\Services\DeliveryService;
use App\Services\GoodsReceiptService;
use App\Services\PaymentService;
use App\Services\SalesOrderService;
use App\Services\SupplierInvoiceService;
use App\Services\TransferService;
use Database\Seeders\PurchaseDemoSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReversalTest extends TestCase
{
    use RefreshDatabase;

    private MaterialVariant $variant;

    private SupplierInvoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->seed(PurchaseDemoSeeder::class); // merkezde 60 adet, satıcıya 7.920 TL borç

        $this->variant = MaterialVariant::where('sku', 'TSH-001-M-SYH')->firstOrFail();
        $this->invoice = SupplierInvoice::firstOrFail();
    }

    private function user(string $role): User
    {
        return User::where('email', "$role@mini-erp.test")->firstOrFail();
    }

    private function balance(string $code): float
    {
        return Account::where('code', $code)->firstOrFail()->balance();
    }

    private function assertRejected(callable $action): void
    {
        try {
            $action();
        } catch (DomainException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('İşlem reddedilmeliydi.');
    }

    private function openRegister(): CashSession
    {
        $store = Warehouse::where('code', 'MGZ1')->firstOrFail();
        $transfers = app(TransferService::class);
        $transfers->receive($transfers->ship(Warehouse::main(), $store, [
            ['material_variant_id' => $this->variant->id, 'quantity' => 10],
        ]));

        return app(CashRegisterService::class)->open($store, $this->user('cashier'), 500);
    }

    private function sell(CashSession $session, int $quantity, string $method = 'cash'): PosSale
    {
        return app(CashRegisterService::class)->sell($session, [
            ['material_variant_id' => $this->variant->id, 'quantity' => $quantity],
        ], $method);
    }

    public function test_odeme_iptali_borcu_yeniden_acar(): void
    {
        $service = app(PaymentService::class);
        $payment = $service->paySupplier($this->invoice, 5000);
        $reversal = $service->reverse($payment);

        $this->assertSame(7920.0, $this->invoice->openAmount());
        $this->assertSame(0.0, $this->balance('102'));
        $this->assertSame(-7920.0, $this->balance('320'));
        $this->assertSame(2, Payment::count()); // silinmedi

        $this->assertRejected(fn () => $service->reverse($payment));
        $this->assertRejected(fn () => $service->reverse($reversal));
    }

    public function test_satici_faturasi_iptal_edilip_ayni_numarayla_yeniden_girilir(): void
    {
        $service = app(SupplierInvoiceService::class);
        $service->reverse($this->invoice);

        $this->assertSame(0.0, $this->balance('320'));
        $this->assertSame(0.0, $this->balance('191'));
        $this->assertSame(-7200.0, $this->balance('329.01')); // mal geldi, faturası yine bekleniyor
        $this->assertSame(0.0, $this->invoice->openAmount());

        $order = PurchaseOrder::firstOrFail();
        $lines = [$order->items()->firstOrFail()->id => ['quantity' => 60, 'unit_price' => 120]];
        $again = fn () => $service->post($order, $this->invoice->vendor_invoice_number, $lines);

        $this->assertSame(7920.0, $again()->openAmount());
        $this->assertRejected($again);
    }

    public function test_odenmis_fatura_once_odeme_iptaliyle_iptal_edilir(): void
    {
        $payment = app(PaymentService::class)->paySupplier($this->invoice, 100);
        $cancel = fn () => app(SupplierInvoiceService::class)->reverse($this->invoice);

        $this->assertRejected($cancel);
        app(PaymentService::class)->reverse($payment);
        $cancel();

        $this->assertSame(0.0, $this->balance('320'));
        $this->assertRejected(fn () => app(PaymentService::class)->paySupplier($this->invoice, 100)); // iptal fatura ödenemez
    }

    public function test_fatura_iptalinden_sonra_mal_girisi_de_iptal_edilebilir(): void
    {
        $receipt = MaterialDocument::where('movement_type', '101')->firstOrFail();
        $cancel = fn () => app(GoodsReceiptService::class)->reverse($receipt);

        $this->assertRejected($cancel);
        app(SupplierInvoiceService::class)->reverse($this->invoice);
        $cancel();

        $this->assertSame(0, $this->variant->stock());
        $this->assertSame(0.0, $this->balance('153'));
        $this->assertSame(0.0, $this->balance('329.01'));
    }

    public function test_musteri_faturasi_iptali_geliri_siler_ve_yeniden_kesilebilir(): void
    {
        $order = app(SalesOrderService::class)->create(Partner::where('code', 'BP-002')->firstOrFail(), [
            ['material_variant_id' => $this->variant->id, 'quantity' => 10, 'unit_price' => 299.90],
        ]);
        app(DeliveryService::class)->post($order, [$order->items()->firstOrFail()->id => 10]);

        $service = app(CustomerInvoiceService::class);
        $service->reverse($service->post($order));

        $this->assertSame(0.0, $this->balance('120'));
        $this->assertSame(0.0, $this->balance('600'));
        $this->assertSame(0.0, $this->balance('391'));

        $this->assertSame(3298.9, $service->post($order)->openAmount());
        $this->assertSame(3, CustomerInvoice::count());
    }

    public function test_magaza_iadesi_mali_ve_parayi_geri_verir(): void
    {
        $session = $this->openRegister();
        $sale = $this->sell($session, 3);
        $service = app(CashRegisterService::class);

        $return = $service->refund($session, $sale, [$this->variant->id => 1]);

        $this->assertSame('-329.89', $return->gross_amount);
        $this->assertSame(8, $this->variant->stock($session->warehouse));
        $this->assertSame(299.9, $this->balance('610'));
        $this->assertSame(240.0, $this->balance('621')); // 3 satıldı, 1 döndü: 2 x 120
        $this->assertSame($this->variant->stockValue(), $this->balance('153'));
        $this->assertSame(1159.78, $session->calculateExpectedCash()); // 500 + 3 x 329,89 - 329,89

        $this->assertRejected(fn () => $service->refund($session, $sale, [$this->variant->id => 3])); // 2 kaldı
        $this->assertRejected(fn () => $service->refund($session, $return, [$this->variant->id => 1]));

        $service->refund($session, $sale, [$this->variant->id => 2]);
        $this->assertSame(500.0, $this->balance('100'));
        $this->assertSame(0.0, round($this->balance('600') + $this->balance('610'), 2));
        $this->assertSame(0.0, $this->balance('621'));
    }

    public function test_kart_iadesi_cekmeceye_dokunmaz_ve_bos_kasadan_nakit_verilmez(): void
    {
        $session = $this->openRegister();
        $service = app(CashRegisterService::class);

        $service->refund($session, $this->sell($session, 1, 'card'), [$this->variant->id => 1]);
        $this->assertSame(0.0, $this->balance('108'));
        $this->assertSame(500.0, $session->calculateExpectedCash());

        $sale = $this->sell($session, 2); // 659,78
        $service->close($session, $this->user('cashier'), 1159.78);
        $next = $service->open($session->warehouse, $this->user('cashier'), 100);

        $this->assertRejected(fn () => $service->refund($next, $sale, [$this->variant->id => 1]));
    }

    public function test_iptal_ve_iade_ekranlari(): void
    {
        $session = $this->openRegister();
        $sale = $this->sell($session, 2);

        $this->actingAs($this->user('cashier'));
        $this->get(route('registers.refund.form', ['session' => $session, 'number' => '999']))->assertRedirect()->assertSessionHasErrors();
        $this->get(route('registers.refund.form', ['session' => $session, 'number' => $sale->number]))->assertOk()->assertSee('İadeyi kaydet');
        $this->post(route('registers.refund', [$session, $sale]), ['quantities' => [$this->variant->id => 1]])->assertSessionHasNoErrors();
        $this->get(route('registers.show', $session))->assertOk()->assertSee('-329,89');
        $this->post(route('supplier-invoices.reverse', $this->invoice))->assertForbidden();

        $this->actingAs($this->user('treasury'));
        $this->post(route('payments.pay', $this->invoice), ['amount' => 100]);
        $this->post(route('payments.reverse', Payment::firstOrFail()))->assertSessionHasNoErrors();
        $this->get('/odemeler')->assertOk()->assertSee('İptal belgesi')->assertSee('7.920,00');

        $this->actingAs($this->user('accounting'));
        $this->post(route('supplier-invoices.reverse', $this->invoice))->assertSessionHasNoErrors();
        $this->get(route('orders.show', PurchaseOrder::firstOrFail()))->assertOk()->assertSee('İptal edildi');
        $this->assertDatabaseHas('audit_logs', ['user_id' => $this->user('accounting')->id, 'action' => 'created']);
    }
}
