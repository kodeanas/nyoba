<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Upgrade rank bayar selisih (kategori Rank) dan cara menghitung harga rank yang sudah dimiliki.
     */
    public function up(): void
    {
        Schema::table('product_categories', function (Blueprint $table) {
            $table->boolean('upgrade_enabled')->default(false)->after('duration_options');
            $table->string('upgrade_owned_price', 10)->default('normal')->after('upgrade_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('product_categories', function (Blueprint $table) {
            $table->dropColumn(['upgrade_enabled', 'upgrade_owned_price']);
        });
    }
};
