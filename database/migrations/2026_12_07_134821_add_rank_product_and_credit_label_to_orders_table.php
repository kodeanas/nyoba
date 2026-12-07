<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * rank_product_id: rank permanen yang didapat dari pesanan ini (produk rank itu sendiri, atau rank di dalam paket).
     * credit_label: keterangan potongan harga, mis. "Potongan Noctis" atau "Crescent sudah dimiliki".
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('rank_product_id')->nullable()->after('grants_permanent_rank')->constrained('products')->nullOnDelete();
            $table->string('credit_label', 100)->nullable()->after('upgrade_credit_coins');
        });

        DB::table('orders')->where('grants_permanent_rank', true)->update(['rank_product_id' => DB::raw('product_id')]);
        DB::table('orders')->whereNotNull('upgrade_from_name')->orderBy('id')->each(function (object $order): void {
            DB::table('orders')->where('id', $order->id)->update(['credit_label' => 'Potongan '.$order->upgrade_from_name]);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rank_product_id');
            $table->dropColumn('credit_label');
        });
    }
};
