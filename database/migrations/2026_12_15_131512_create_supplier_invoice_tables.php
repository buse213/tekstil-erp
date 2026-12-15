<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('accounts')->insert([
            ['code' => '191', 'name' => 'İndirilecek KDV'],
            ['code' => '320', 'name' => 'Satıcılar'],
        ]);

        DB::table('number_ranges')->insert(['key' => 'IV', 'next_number' => 5100000001]);

        // SAP: RBKP (gelen fatura başlığı)
        Schema::create('supplier_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->string('vendor_invoice_number', 30);
            $table->foreignId('partner_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->date('posting_date');
            $table->decimal('net_amount', 15, 2);
            $table->decimal('vat_amount', 15, 2);
            $table->decimal('gross_amount', 15, 2);
            $table->timestamps();

            // Aynı satıcının aynı faturası iki kez girilemez.
            $table->unique(['partner_id', 'vendor_invoice_number']);
        });

        // SAP: RSEG (gelen fatura kalemi)
        Schema::create('supplier_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 15, 2);
            $table->decimal('vat_rate', 5, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_invoice_items');
        Schema::dropIfExists('supplier_invoices');
        DB::table('number_ranges')->where('key', 'IV')->delete();
        DB::table('accounts')->whereIn('code', ['191', '320'])->delete();
    }
};
