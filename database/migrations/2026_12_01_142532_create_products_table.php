<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Produk store. Harga dalam Coin (satu dompet Coin untuk semua server).
     * type_attributes = kolom khusus sesuai tipe kategori (ikon/prefix/warna/tingkat rank, jumlah mata uang, gambar item, dll).
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_category_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->unsignedInteger('price_coins');
            $table->unsignedInteger('compare_at_coins')->nullable();
            $table->string('badge', 30)->nullable();
            $table->unsignedInteger('duration_days')->nullable()->comment('null = permanen');
            $table->string('short_description')->nullable();
            $table->json('benefits')->nullable();
            $table->json('delivery_commands')->nullable();
            $table->json('type_attributes')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['product_category_id', 'slug']);
            $table->index(['product_category_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
