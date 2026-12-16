<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SAP: T001L (depo yerleri)
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name');
            $table->string('type', 10); // main: merkez, store: mağaza, transit: yolda
            $table->timestamps();
        });

        DB::table('warehouses')->insert([
            ['code' => 'MRK', 'name' => 'Merkez Depo', 'type' => 'main'],
            ['code' => 'MGZ1', 'name' => 'Manisa Mağaza', 'type' => 'store'],
            ['code' => 'MGZ2', 'name' => 'İzmir Mağaza', 'type' => 'store'],
            ['code' => 'YOLDA', 'name' => 'Yoldaki Stok', 'type' => 'transit'],
        ]);

        // Var olan veriyi koruyan geçiş: önce boş sütun aç, eski hareketleri merkeze yaz, sonra zorunlu yap.
        Schema::table('material_document_items', function (Blueprint $table) {
            $table->unsignedBigInteger('warehouse_id')->nullable();
        });

        DB::table('material_document_items')->update([
            'warehouse_id' => DB::table('warehouses')->where('code', 'MRK')->value('id'),
        ]);

        Schema::table('material_document_items', function (Blueprint $table) {
            $table->unsignedBigInteger('warehouse_id')->nullable(false)->change();
            $table->foreign('warehouse_id')->references('id')->on('warehouses')->restrictOnDelete();
        });

        DB::table('number_ranges')->insert(['key' => 'TR', 'next_number' => 3000001]);

        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('from_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('to_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->string('status', 20)->default('in_transit'); // in_transit, received, cancelled
            $table->timestamps();
        });

        Schema::create('stock_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_transfer_id')->constrained()->restrictOnDelete();
            $table->foreignId('material_variant_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_cost', 15, 2);
            $table->timestamps();
        });

        Schema::table('material_documents', function (Blueprint $table) {
            $table->foreignId('stock_transfer_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('material_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stock_transfer_id');
        });

        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');

        Schema::table('material_document_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('warehouse_id');
        });

        Schema::dropIfExists('warehouses');
        DB::table('number_ranges')->where('key', 'TR')->delete();
    }
};
