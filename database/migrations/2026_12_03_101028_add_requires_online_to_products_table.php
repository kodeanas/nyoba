<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Produk otomatis yang command-nya butuh pemain online (mis. memberi item ke inventory):
     * plugin menahan pengirimannya sampai pemain join.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('requires_online')->default(false)->after('delivery_commands');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('requires_online');
        });
    }
};
