<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Top up bisa dibayar lewat Midtrans atau Tripay (dipilih di Global Setting). Top up lama tetap tercatat Midtrans.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coin_top_ups', function (Blueprint $table) {
            $table->string('gateway', 20)->default('midtrans')->after('status');
            $table->string('gateway_mode', 20)->nullable()->after('gateway');
            $table->string('checkout_url')->nullable()->after('snap_redirect_url');
            $table->string('qr_url')->nullable()->after('checkout_url');
            $table->text('qr_string')->nullable()->after('qr_url');
        });
    }

    public function down(): void
    {
        Schema::table('coin_top_ups', function (Blueprint $table) {
            $table->dropColumn(['gateway', 'gateway_mode', 'checkout_url', 'qr_url', 'qr_string']);
        });
    }
};
