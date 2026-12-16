<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('number_ranges')->insert(['key' => 'RR', 'next_number' => 8000001]);

        // Kasiyerin iade isteği. Onaylanana kadar stok, kasa ve muhasebe değişmez.
        Schema::create('refund_requests', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('cash_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('pos_sale_id')->constrained()->restrictOnDelete();          // iade edilecek fiş
            $table->foreignId('return_sale_id')->nullable()->constrained('pos_sales')->restrictOnDelete(); // onayla oluşan iade fişi
            $table->json('quantities'); // [ürün id => miktar]
            $table->string('reason', 200);
            $table->string('status', 20)->default('pending'); // pending, approved, rejected
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refund_requests');
        DB::table('number_ranges')->where('key', 'RR')->delete();
    }
};
