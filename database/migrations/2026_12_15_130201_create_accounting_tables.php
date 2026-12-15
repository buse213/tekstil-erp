<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SAP: SKA1 (hesap planı)
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name');
            $table->timestamps();
        });

        DB::table('accounts')->insert([
            ['code' => '153', 'name' => 'Ticari Mallar'],
            ['code' => '329.01', 'name' => 'Mal Girişi / Fatura Ara Hesabı (GR/IR)'],
        ]);

        DB::table('number_ranges')->insert(['key' => 'FI', 'next_number' => 1000000001]);

        // SAP: BKPF (muhasebe belgesi başlığı)
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->date('posting_date');
            $table->string('description');
            $table->morphs('source'); // kaydı doğuran belge
            $table->foreignId('reversed_entry_id')->nullable()->unique()
                ->constrained('journal_entries')->restrictOnDelete();
            $table->timestamps();
        });

        // SAP: BSEG (muhasebe belgesi kalemi)
        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained()->restrictOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->decimal('debit', 15, 2)->default(0);  // borç
            $table->decimal('credit', 15, 2)->default(0); // alacak
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('accounts');
        DB::table('number_ranges')->where('key', 'FI')->delete();
    }
};
