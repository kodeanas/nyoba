<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pesanan store. Nama produk, kategori, dan harga disalin saat beli supaya riwayat tetap utuh walau produk diubah/dihapus.
     * Produk custom: pemain kirim kode ke WhatsApp admin, admin menandai selesai (kode terpakai) atau menolak (Coin kembali).
     */
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique();
            $table->foreignId('server_id')->constrained()->restrictOnDelete();
            $table->foreignId('player_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');
            $table->string('category_name');
            $table->unsignedInteger('price_coins');
            $table->string('fulfillment_mode', 20);
            $table->json('custom_inputs')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('admin_note', 500)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['server_id', 'status', 'created_at']);
            $table->index(['player_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
