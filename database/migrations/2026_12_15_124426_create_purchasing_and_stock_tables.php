<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SAP: NRIV (numara aralıkları)
        Schema::create('number_ranges', function (Blueprint $table) {
            $table->string('key', 10)->primary();
            $table->unsignedBigInteger('next_number');
        });

        DB::table('number_ranges')->insert([
            ['key' => 'PO', 'next_number' => 4500000001],
            ['key' => 'MD', 'next_number' => 5000000001],
        ]);

        // SAP: EKKO (sipariş başlığı)
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('partner_id')->constrained()->restrictOnDelete();
            $table->date('order_date');
            $table->string('status', 20)->default('open'); // open, partial, completed
            $table->timestamps();
        });

        // SAP: EKPO (sipariş kalemi)
        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('material_variant_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 15, 2);
            $table->timestamps();
        });

        // SAP: MKPF (malzeme belgesi başlığı)
        Schema::create('material_documents', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->string('movement_type', 3); // 101: mal girişi, 102: iptali
            $table->date('posting_date');
            $table->foreignId('purchase_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('reversed_document_id')->nullable()->unique()
                ->constrained('material_documents')->restrictOnDelete();
            $table->timestamps();
        });

        // SAP: MSEG (malzeme belgesi kalemi)
        Schema::create('material_document_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_document_id')->constrained()->restrictOnDelete();
            $table->foreignId('material_variant_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->integer('quantity'); // giriş +, çıkış -
            $table->decimal('unit_cost', 15, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_document_items');
        Schema::dropIfExists('material_documents');
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('number_ranges');
    }
};
