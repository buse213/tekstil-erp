<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('accounts')->insert(['code' => '610', 'name' => 'Satıştan İadeler']);

        // İptal belgesi, hangi belgeyi iptal ettiğini tutar. unique: bir belge yalnızca bir kez iptal edilir.
        foreach (['payments', 'supplier_invoices', 'customer_invoices'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->foreignId('reversed_id')->nullable()->unique()->constrained($name)->restrictOnDelete();
            });
        }

        // İade, hangi fişten yapıldığını tutar. Bir fişten birkaç kez parça parça iade olabilir.
        Schema::table('pos_sales', function (Blueprint $table) {
            $table->foreignId('original_sale_id')->nullable()->constrained('pos_sales')->restrictOnDelete();
        });

        // İptal ve iade eksi miktarla yazılır.
        foreach (['supplier_invoice_items', 'customer_invoice_items', 'pos_sale_items'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->integer('quantity')->change();
            });
        }

        // İptal edilen faturanın doğrusu aynı numarayla girilebilsin. Çift kayıt kontrolü artık serviste.
        Schema::table('supplier_invoices', function (Blueprint $table) {
            $table->index(['partner_id', 'vendor_invoice_number'], 'supplier_invoices_vendor_number_index');
        });
        Schema::table('supplier_invoices', function (Blueprint $table) {
            $table->dropUnique(['partner_id', 'vendor_invoice_number']);
        });
    }

    public function down(): void
    {
        Schema::table('supplier_invoices', function (Blueprint $table) {
            $table->unique(['partner_id', 'vendor_invoice_number']);
        });
        Schema::table('supplier_invoices', function (Blueprint $table) {
            $table->dropIndex('supplier_invoices_vendor_number_index');
        });

        Schema::table('pos_sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('original_sale_id');
        });

        foreach (['payments', 'supplier_invoices', 'customer_invoices'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropForeign(['reversed_id']);
                $table->dropUnique(['reversed_id']);
                $table->dropColumn('reversed_id');
            });
        }

        DB::table('accounts')->where('code', '610')->delete();
    }
};
