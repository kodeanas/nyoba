<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pilihan durasi kategori, mis. [30, 60, null] (null = Permanen). Kosong = produk tanpa pilihan durasi.
     */
    public function up(): void
    {
        Schema::table('product_categories', function (Blueprint $table) {
            $table->json('duration_options')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('product_categories', function (Blueprint $table) {
            $table->dropColumn('duration_options');
        });
    }
};
