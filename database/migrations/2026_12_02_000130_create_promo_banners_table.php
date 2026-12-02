<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Banner promo carousel di beranda, per server. Semua teks, warna, gambar, dan tombolnya diatur dari admin.
     */
    public function up(): void
    {
        Schema::create('promo_banners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('badge_text', 40)->nullable();
            $table->string('badge_icon', 30)->nullable();
            $table->string('badge_tone', 20)->default('red');
            $table->string('title', 60);
            $table->string('highlight', 60)->nullable();
            $table->string('description', 200)->nullable();
            $table->string('cta_label', 30)->nullable();
            $table->string('cta_url', 255)->nullable();
            $table->string('tone', 20)->default('gold');
            $table->string('image_path')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['server_id', 'is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promo_banners');
    }
};
