<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('accounts')->insert(['code' => '102', 'name' => 'Bankalar']);
        DB::table('number_ranges')->insert(['key' => 'PY', 'next_number' => 1500000001]);

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->morphs('invoice'); // satıcı faturası veya müşteri faturası
            $table->foreignId('partner_id')->constrained()->restrictOnDelete();
            $table->date('posting_date');
            $table->decimal('amount', 15, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        DB::table('number_ranges')->where('key', 'PY')->delete();
        DB::table('accounts')->where('code', '102')->delete();
    }
};
