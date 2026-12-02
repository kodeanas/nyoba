<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cara pengiriman produk: automatic (command server) atau manual (custom, diproses admin lewat kode + WhatsApp).
     * custom_fields = isian yang diisi pemain sebelum membeli produk manual.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('fulfillment_mode', 20)->default('automatic')->after('duration_days');
            $table->json('custom_fields')->nullable()->after('delivery_commands');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['fulfillment_mode', 'custom_fields']);
        });
    }
};
