<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Beden/renk kırılımı. Stok bu seviyede takip edilecek.
    public function up(): void
    {
        Schema::create('material_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_id')->constrained()->restrictOnDelete();
            $table->string('sku', 50)->unique();
            $table->string('size', 10);
            $table->string('color', 30);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['material_id', 'size', 'color']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_variants');
    }
};
