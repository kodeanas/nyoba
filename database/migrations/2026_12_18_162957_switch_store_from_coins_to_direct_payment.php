<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Store berhenti memakai Coin: produk dibayar langsung (QRIS Midtrans/Tripay) dalam Rupiah.
 * Harga Coin dikonversi ×1.000 (kurs lama 1 Coin = Rp1.000). Pesanan & data Coin dari masa uji coba dihapus.
 */
return new class extends Migration
{
    /** Kurs Coin lama ke Rupiah. */
    private const RUPIAH_PER_COIN = 1000;

    public function up(): void
    {
        DB::table('order_deliveries')->delete();
        DB::table('orders')->delete();
        DB::table('settings')->whereIn('key', ['custom_topup_enabled', 'custom_topup_min_price', 'custom_topup_max_price'])->delete();

        Schema::dropIfExists('coin_transactions');
        Schema::dropIfExists('coin_top_ups');
        Schema::dropIfExists('coin_packages');

        Schema::table('players', function (Blueprint $table) {
            $table->dropColumn('coin_balance');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->renameColumn('price_coins', 'price');
        });

        DB::table('products')->orderBy('id')->each(function (object $product): void {
            DB::table('products')->where('id', $product->id)->update([
                'price' => $product->price * self::RUPIAH_PER_COIN,
                'discount_value' => $product->discount_type === 'fixed' && $product->discount_value !== null
                    ? $product->discount_value * self::RUPIAH_PER_COIN
                    : $product->discount_value,
                'duration_prices' => $this->convertDurationPrices($product->duration_prices),
            ]);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->renameColumn('price_coins', 'price');
            $table->renameColumn('upgrade_credit_coins', 'upgrade_credit');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->json('delivery_commands')->nullable()->after('custom_inputs');
            $table->boolean('delivery_requires_online')->default(false)->after('delivery_commands');
            $table->string('gateway', 20)->nullable()->after('status');
            $table->string('gateway_mode', 20)->nullable()->after('gateway');
            $table->string('snap_token')->nullable()->after('gateway_mode');
            $table->string('snap_redirect_url')->nullable()->after('snap_token');
            $table->string('checkout_url')->nullable()->after('snap_redirect_url');
            $table->string('qr_url')->nullable()->after('checkout_url');
            $table->text('qr_string')->nullable()->after('qr_url');
            $table->string('gateway_transaction_id')->nullable()->after('qr_string');
            $table->string('gateway_status', 30)->nullable()->after('gateway_transaction_id');
            $table->string('payment_type', 30)->nullable()->after('gateway_status');
            $table->timestamp('expires_at')->nullable()->after('payment_type');
            $table->timestamp('paid_at')->nullable()->after('expires_at');
            $table->index(['status', 'expires_at']);
        });
    }

    /**
     * Hanya mengembalikan struktur kolom; tabel & saldo Coin yang dihapus tidak dipulihkan.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['status', 'expires_at']);
            $table->dropColumn([
                'delivery_commands', 'delivery_requires_online', 'gateway', 'gateway_mode', 'snap_token', 'snap_redirect_url',
                'checkout_url', 'qr_url', 'qr_string', 'gateway_transaction_id', 'gateway_status', 'payment_type', 'expires_at', 'paid_at',
            ]);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->renameColumn('price', 'price_coins');
            $table->renameColumn('upgrade_credit', 'upgrade_credit_coins');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->renameColumn('price', 'price_coins');
        });

        Schema::table('players', function (Blueprint $table) {
            $table->unsignedInteger('coin_balance')->default(0);
        });
    }

    /**
     * Harga per durasi: kunci "price_coins" → "price", nominal (dan potongan tetap) ×1.000.
     */
    private function convertDurationPrices(?string $json): ?string
    {
        $prices = $json === null ? null : json_decode($json, true);

        if (! is_array($prices)) {
            return $json;
        }

        foreach ($prices as $key => $row) {
            if (! is_array($row)) {
                continue;
            }

            $row['price'] = isset($row['price_coins']) ? (int) $row['price_coins'] * self::RUPIAH_PER_COIN : ($row['price'] ?? null);
            unset($row['price_coins']);

            if (($row['discount_type'] ?? null) === 'fixed' && isset($row['discount_value'])) {
                $row['discount_value'] = (int) $row['discount_value'] * self::RUPIAH_PER_COIN;
            }

            $prices[$key] = $row;
        }

        return json_encode($prices);
    }
};
