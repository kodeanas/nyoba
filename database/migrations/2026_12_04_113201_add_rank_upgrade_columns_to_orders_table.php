<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * grants_permanent_rank: pesanan rank permanen di kategori upgrade (ikut dihitung sebagai rank milik pemain).
     * upgrade_from_*: rank permanen yang dimiliki saat membeli upgrade, beserta potongannya.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('grants_permanent_rank')->default(false)->after('option_label');
            $table->foreignId('upgrade_from_product_id')->nullable()->after('grants_permanent_rank')->constrained('products')->nullOnDelete();
            $table->string('upgrade_from_name', 60)->nullable()->after('upgrade_from_product_id');
            $table->unsignedInteger('upgrade_credit_coins')->nullable()->after('upgrade_from_name');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('upgrade_from_product_id');
            $table->dropColumn(['grants_permanent_rank', 'upgrade_from_name', 'upgrade_credit_coins']);
        });
    }
};
