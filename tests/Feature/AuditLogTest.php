<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\MaterialVariant;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\PurchaseDemoSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function user(string $role): User
    {
        return User::where('email', "$role@mini-erp.test")->firstOrFail();
    }

    private function variantId(): int
    {
        return MaterialVariant::where('sku', 'TSH-001-M-SYH')->firstOrFail()->id;
    }

    public function test_her_adimi_yapan_kisi_kaydedilir(): void
    {
        $this->actingAs($this->user('purchasing'))->post('/siparisler', [
            'partner_id' => Partner::where('code', 'BP-001')->firstOrFail()->id,
            'items' => [['material_variant_id' => $this->variantId(), 'quantity' => 10, 'unit_price' => 120]],
        ]);
        $order = PurchaseOrder::firstOrFail();

        $this->actingAs($this->user('warehouse'))->post(route('orders.receive', $order), [
            'warehouse_id' => Warehouse::main()->id,
            'quantities' => [$order->items()->firstOrFail()->id => 10],
        ]);

        $logs = AuditLog::orderBy('id')->get();
        $this->assertSame(['purchasing', 'warehouse'], $logs->map(fn ($log) => $log->user->role->value)->all());
        $this->assertSame("Satınalma siparişi {$order->number} oluşturuldu", $logs[0]->description);
        $this->assertStringStartsWith('Mal girişi', $logs[1]->description);
    }

    public function test_reddedilen_islem_iz_birakmaz(): void
    {
        $this->seed(PurchaseDemoSeeder::class);
        $count = AuditLog::count();

        $this->actingAs($this->user('warehouse'))->post('/transferler', [
            'from_warehouse_id' => Warehouse::main()->id,
            'to_warehouse_id' => Warehouse::where('code', 'MGZ1')->firstOrFail()->id,
            'items' => [['material_variant_id' => $this->variantId(), 'quantity' => 999]],
        ])->assertSessionHasErrors();

        $this->assertSame($count, AuditLog::count());
    }

    public function test_durum_degisikligi_kaydedilir(): void
    {
        $this->seed(PurchaseDemoSeeder::class);
        $this->actingAs($this->user('warehouse'))->post('/transferler', [
            'from_warehouse_id' => Warehouse::main()->id,
            'to_warehouse_id' => Warehouse::where('code', 'MGZ1')->firstOrFail()->id,
            'items' => [['material_variant_id' => $this->variantId(), 'quantity' => 5]],
        ]);
        $transfer = StockTransfer::firstOrFail();
        $this->post(route('transfers.receive', $transfer));

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->user('warehouse')->id,
            'description' => "Transfer {$transfer->number}: teslim alındı",
        ]);
    }

    public function test_girisler_kaydedilir_ama_sifre_yazilmaz(): void
    {
        $this->post('/giris', ['email' => 'admin@mini-erp.test', 'password' => 'gizli-deneme']);
        $this->post('/giris', ['email' => 'admin@mini-erp.test', 'password' => 'password']);
        $this->post('/cikis');

        $this->assertSame(['login_failed', 'login', 'logout'], AuditLog::orderBy('id')->pluck('action')->all());
        $this->assertStringNotContainsString('gizli-deneme', AuditLog::all()->toJson());
    }

    public function test_kayit_degistirilemez_ve_silinemez(): void
    {
        $log = AuditLog::record('login', 'Giriş yaptı', userId: $this->user('admin')->id);

        try {
            $log->update(['description' => 'başka']);
            $this->fail('Kayıt değiştirildi.');
        } catch (DomainException) {
            $this->assertSame('Giriş yaptı', $log->fresh()->description);
        }

        $this->expectException(DomainException::class);
        $log->delete();
    }

    public function test_ekran_filtre_ve_yetki(): void
    {
        $this->seed(PurchaseDemoSeeder::class);

        $this->actingAs($this->user('warehouse'))->get('/islem-gecmisi')->assertForbidden();

        $order = PurchaseOrder::firstOrFail();
        $this->actingAs($this->user('admin'));
        $this->get('/islem-gecmisi')->assertOk()->assertSee('Sistem')->assertSee('Mal girişi iptali');
        $this->get("/islem-gecmisi?search={$order->number}")->assertOk()
            ->assertSee(route('orders.show', $order))
            ->assertDontSee('Mal girişi iptali');
        $this->get('/islem-gecmisi?user_id=' . $this->user('sales')->id)->assertOk()->assertSee('Kayıt bulunamadı');
    }
}
