<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Harga coret diganti diskon: price_coins = harga normal, diskon bisa potongan Coin tetap (fixed) atau persen.
     * Data lama dipindahkan: harga normal = harga coret lama, diskon fixed = selisihnya.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('discount_type', 10)->nullable()->after('price_coins')->comment('null = tanpa diskon, fixed | percent');
            $table->unsignedInteger('discount_value')->nullable()->after('discount_type');
        });

        DB::table('products')
            ->whereNotNull('compare_at_coins')
            ->whereColumn('compare_at_coins', '>', 'price_coins')
            ->update([
                'discount_type' => 'fixed',
                'discount_value' => DB::raw('compare_at_coins - price_coins'),
                'price_coins' => DB::raw('compare_at_coins'),
            ]);

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('compare_at_coins');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('compare_at_coins')->nullable()->after('price_coins');
        });

        foreach (DB::table('products')->whereNotNull('discount_type')->get() as $product) {
            $discount = $product->discount_type === 'percent'
                ? (int) round($product->price_coins * $product->discount_value / 100)
                : (int) $product->discount_value;

            DB::table('products')->where('id', $product->id)->update([
                'compare_at_coins' => $product->price_coins,
                'price_coins' => max($product->price_coins - $discount, 0),
            ]);
        }

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['discount_type', 'discount_value']);
        });
    }
};
