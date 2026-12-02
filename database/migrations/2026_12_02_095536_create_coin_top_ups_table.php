<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Transaksi top up Coin via Midtrans Snap (QRIS). `code` = order_id di Midtrans.
     * Nama paket, jumlah Coin, dan harga disalin saat checkout supaya riwayat tetap utuh walau paket diubah/dihapus.
     */
    public function up(): void
    {
        Schema::create('coin_top_ups', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->foreignId('player_id')->constrained()->restrictOnDelete();
            $table->foreignId('coin_package_id')->nullable()->constrained()->nullOnDelete();
            $table->string('package_name', 60);
            $table->unsignedInteger('coin_amount');
            $table->unsignedInteger('price')->comment('Rupiah, = gross_amount di Midtrans');
            $table->string('status', 20)->default('pending');
            $table->string('snap_token', 100)->nullable();
            $table->string('snap_redirect_url')->nullable();
            $table->string('gateway_transaction_id', 64)->nullable();
            $table->string('gateway_status', 30)->nullable()->comment('transaction_status terakhir dari Midtrans');
            $table->string('payment_type', 30)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'expires_at']);
            $table->index(['player_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coin_top_ups');
    }
};
