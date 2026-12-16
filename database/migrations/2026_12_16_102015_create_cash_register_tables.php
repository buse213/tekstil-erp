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
            ['code' => '100', 'name' => 'Kasa'],
            ['code' => '108', 'name' => 'Diğer Hazır Değerler (Kredi Kartı)'],
        ]);

        DB::table('number_ranges')->insert([
            ['key' => 'KS', 'next_number' => 6000001],
            ['key' => 'PS', 'next_number' => 7000001],
        ]);

        // Bir mağazanın bir kasa günü: açılış -> satışlar -> kapanış
        Schema::create('cash_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('status', 10)->default('open'); // open, closed
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->decimal('opening_float', 15, 2);            // bozuk para
            $table->decimal('expected_cash', 15, 2)->nullable(); // olması gereken
            $table->decimal('counted_cash', 15, 2)->nullable();  // çekmeceden çıkan
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('pos_sales', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('cash_session_id')->constrained()->restrictOnDelete();
            $table->string('payment_method', 10); // cash, card
            $table->date('posting_date');
            $table->decimal('net_amount', 15, 2);
            $table->decimal('vat_amount', 15, 2);
            $table->decimal('gross_amount', 15, 2);
            $table->timestamps();
        });

        Schema::create('pos_sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pos_sale_id')->constrained()->restrictOnDelete();
            $table->foreignId('material_variant_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 15, 2); // KDV dahil etiket fiyatı
            $table->decimal('vat_rate', 5, 2);
            $table->timestamps();
        });

        Schema::table('material_documents', function (Blueprint $table) {
            $table->foreignId('pos_sale_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('material_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pos_sale_id');
        });

        Schema::dropIfExists('pos_sale_items');
        Schema::dropIfExists('pos_sales');
        Schema::dropIfExists('cash_sessions');
        DB::table('number_ranges')->whereIn('key', ['KS', 'PS'])->delete();
        DB::table('accounts')->whereIn('code', ['100', '108'])->delete();
    }
};
