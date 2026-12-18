<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Banyak gambar per produk (berurutan, yang pertama = gambar utama).
     * Gambar tunggal item/paket di type_attributes.image_path dipindah ke sini.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('images')->nullable()->after('type_attributes');
        });

        foreach (DB::table('products')->whereNotNull('type_attributes')->get(['id', 'type_attributes']) as $product) {
            $attributes = json_decode($product->type_attributes, true);

            if (! is_array($attributes) || ! array_key_exists('image_path', $attributes)) {
                continue;
            }

            $path = $attributes['image_path'];
            unset($attributes['image_path']);

            DB::table('products')->where('id', $product->id)->update([
                'type_attributes' => json_encode($attributes),
                'images' => is_string($path) && $path !== '' ? json_encode([$path]) : null,
            ]);
        }
    }

    /**
     * Kolom lama hanya menampung satu gambar, jadi yang dikembalikan hanya gambar pertama.
     */
    public function down(): void
    {
        foreach (DB::table('products')->whereNotNull('images')->get(['id', 'type_attributes', 'images']) as $product) {
            DB::table('products')->where('id', $product->id)->update([
                'type_attributes' => json_encode([
                    ...(json_decode((string) $product->type_attributes, true) ?: []),
                    'image_path' => json_decode($product->images, true)[0] ?? null,
                ]),
            ]);
        }

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('images');
        });
    }
};
