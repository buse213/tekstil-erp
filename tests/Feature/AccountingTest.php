<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\MaterialDocument;
use App\Models\MaterialVariant;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Services\AccountingService;
use App\Services\GoodsReceiptService;
use App\Services\PurchaseOrderService;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountingTest extends TestCase
{
    use RefreshDatabase;

    private MaterialVariant $variant;

    private PurchaseOrder $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->variant = MaterialVariant::where('sku', 'TSH-001-M-SYH')->firstOrFail();
        $this->order = app(PurchaseOrderService::class)->create(
            Partner::where('code', 'BP-001')->firstOrFail(),
            [['material_variant_id' => $this->variant->id, 'quantity' => 100, 'unit_price' => 120]],
        );
    }

    private function receive(int $quantity): MaterialDocument
    {
        return app(GoodsReceiptService::class)->post(
            $this->order,
            [$this->order->items()->first()->id => $quantity],
        );
    }

    private function balance(string $code): float
    {
        return Account::where('code', $code)->firstOrFail()->balance();
    }

    public function test_siparis_muhasebe_kaydi_olusturmaz(): void
    {
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_mal_girisi_borc_ve_alacak_yazar(): void
    {
        $this->receive(60);

        $this->assertSame(7200.0, $this->balance('153'));
        $this->assertSame(-7200.0, $this->balance('329.01'));
    }

    public function test_iptal_bakiyeyi_sifirlar_ama_kaydi_silmez(): void
    {
        $document = $this->receive(60);
        app(GoodsReceiptService::class)->reverse($document);

        $this->assertSame(0.0, $this->balance('153'));
        $this->assertSame(2, JournalEntry::count());
    }

    public function test_muhasebe_yazilamazsa_stok_da_yazilmaz(): void
    {
        Account::where('code', '329.01')->delete();

        try {
            $this->receive(60);
            $this->fail('Muhasebe kaydı olmadan mal girişi yapıldı.');
        } catch (ModelNotFoundException) {
            $this->assertSame(0, $this->variant->stock());
            $this->assertSame(0, MaterialDocument::count());
            $this->assertSame(0, JournalEntry::count());
        }
    }

    public function test_dengesiz_kayit_reddedilir(): void
    {
        $this->expectException(DomainException::class);

        app(AccountingService::class)->post('Hatalı', $this->order, [
            ['account' => '153', 'debit' => 100],
            ['account' => '329.01', 'credit' => 90],
        ]);
    }
}
