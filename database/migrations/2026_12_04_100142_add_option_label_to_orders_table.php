<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pilihan durasi yang dibeli, mis. "30 hari" / "Permanen". Null untuk produk tanpa pilihan durasi.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('option_label', 40)->nullable()->after('category_name');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('option_label');
        });
    }
};
