<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('accounts')->insert(['code' => '151', 'name' => 'Yarı Mamuller - Üretim']);
        DB::table('number_ranges')->insert(['key' => 'PR', 'next_number' => 1000001]);

        // SAP: AUFK / AFKO (üretim emri)
        Schema::create('production_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('material_variant_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_cost', 15, 2); // planlanan birim üretim maliyeti
            $table->date('due_date');
            $table->string('status', 20)->default('open'); // open, completed
            $table->unsignedInteger('completed_quantity')->nullable();
            $table->timestamps();
        });

        Schema::table('material_documents', function (Blueprint $table) {
            // unique: bir üretim emri stoğa iki kez girilemez.
            $table->foreignId('production_order_id')->nullable()->unique()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('material_documents', function (Blueprint $table) {
            $table->dropForeign(['production_order_id']);
            $table->dropUnique(['production_order_id']);
            $table->dropColumn('production_order_id');
        });

        Schema::dropIfExists('production_orders');
        DB::table('number_ranges')->where('key', 'PR')->delete();
        DB::table('accounts')->where('code', '151')->delete();
    }
};
