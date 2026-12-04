<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Harga, diskon, dan command per pilihan durasi kategori, dikunci dengan kunci durasi ("30", "permanen").
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('duration_prices')->nullable()->after('duration_days');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('duration_prices');
        });
    }
};
