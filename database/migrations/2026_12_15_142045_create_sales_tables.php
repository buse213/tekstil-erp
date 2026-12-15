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
            ['code' => '120', 'name' => 'Alıcılar'],
            ['code' => '391', 'name' => 'Hesaplanan KDV'],
            ['code' => '600', 'name' => 'Yurt İçi Satışlar'],
            ['code' => '621', 'name' => 'Satılan Ticari Mallar Maliyeti'],
        ]);

        DB::table('number_ranges')->insert([
            ['key' => 'SO', 'next_number' => 1000001],
            ['key' => 'CI', 'next_number' => 90000001],
        ]);

        // SAP: VBAK (satış siparişi başlığı)
        Schema::create('sales_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('partner_id')->constrained()->restrictOnDelete();
            $table->date('order_date');
            $table->string('status', 20)->default('open'); // open, partial, completed
            $table->timestamps();
        });

        // SAP: VBAP (satış siparişi kalemi)
        Schema::create('sales_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('material_variant_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 15, 2);
            $table->decimal('vat_rate', 5, 2);
            $table->timestamps();
        });

        // Sevkiyat da bir malzeme belgesidir: aynı tabloyu kullanır.
        Schema::table('material_documents', function (Blueprint $table) {
            $table->foreignId('sales_order_id')->nullable()->constrained()->restrictOnDelete();
        });

        Schema::table('material_document_items', function (Blueprint $table) {
            $table->foreignId('sales_order_item_id')->nullable()->constrained()->restrictOnDelete();
        });

        // SAP: VBRK (müşteri faturası başlığı)
        Schema::create('customer_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('partner_id')->constrained()->restrictOnDelete();
            $table->foreignId('sales_order_id')->constrained()->restrictOnDelete();
            $table->date('posting_date');
            $table->decimal('net_amount', 15, 2);
            $table->decimal('vat_amount', 15, 2);
            $table->decimal('gross_amount', 15, 2);
            $table->timestamps();
        });

        // SAP: VBRP (müşteri faturası kalemi)
        Schema::create('customer_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('sales_order_item_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 15, 2);
            $table->decimal('vat_rate', 5, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_invoice_items');
        Schema::dropIfExists('customer_invoices');

        Schema::table('material_document_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sales_order_item_id');
        });

        Schema::table('material_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sales_order_id');
        });

        Schema::dropIfExists('sales_order_items');
        Schema::dropIfExists('sales_orders');
        DB::table('number_ranges')->whereIn('key', ['SO', 'CI'])->delete();
        DB::table('accounts')->whereIn('code', ['120', '391', '600', '621'])->delete();
    }
};
