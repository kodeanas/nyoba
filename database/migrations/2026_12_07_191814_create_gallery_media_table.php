<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Isi postingan gallery: foto (disimpan WebP + thumbnail) atau video YouTube. Urutan pertama = sampul.
     */
    public function up(): void
    {
        Schema::create('gallery_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gallery_post_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('path')->nullable();
            $table->string('thumbnail_path')->nullable();
            $table->string('youtube_id', 20)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gallery_media');
    }
};
