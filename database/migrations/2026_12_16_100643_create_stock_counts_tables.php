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
            ['code' => '197', 'name' => 'Sayım ve Tesellüm Noksanları'],
            ['code' => '397', 'name' => 'Sayım ve Tesellüm Fazlaları'],
        ]);

        DB::table('number_ranges')->insert(['key' => 'SC', 'next_number' => 2000001]);

        // SAP: IKPF (sayım belgesi başlığı)
        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('open'); // open, counted, posted, cancelled
            $table->timestamps();
        });

        // SAP: ISEG (sayım belgesi kalemi)
        Schema::create('stock_count_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_count_id')->constrained()->restrictOnDelete();
            $table->foreignId('material_variant_id')->constrained()->restrictOnDelete();
            $table->integer('book_quantity');                 // sayım açıldığında sistemdeki miktar
            $table->unsignedInteger('counted_quantity')->nullable(); // rafta sayılan miktar
            $table->decimal('unit_cost', 15, 2)->nullable();  // farkın işlendiği maliyet
            $table->timestamps();

            $table->unique(['stock_count_id', 'material_variant_id']);
        });

        Schema::table('material_documents', function (Blueprint $table) {
            $table->foreignId('stock_count_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('material_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stock_count_id');
        });

        Schema::dropIfExists('stock_count_items');
        Schema::dropIfExists('stock_counts');
        DB::table('number_ranges')->where('key', 'SC')->delete();
        DB::table('accounts')->whereIn('code', ['197', '397'])->delete();
    }
};
