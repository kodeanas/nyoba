<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Jadwal jual (kosong = selalu dijual) dan batas beli per pemain selama jadwal itu (kosong = tanpa batas).
     * Dipakai paket event, tapi berlaku untuk semua produk.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->timestamp('available_from')->nullable()->after('is_active');
            $table->timestamp('available_until')->nullable()->after('available_from');
            $table->unsignedSmallInteger('purchase_limit')->nullable()->after('available_until');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['available_from', 'available_until', 'purchase_limit']);
        });
    }
};
