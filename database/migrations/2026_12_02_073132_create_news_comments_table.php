<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Komentar berita. Pemain berkomentar dengan nickname-nya; balasan hanya dari staff (parent_id terisi, is_staff).
     * IP disimpan sebagai hash (bukan IP asli) untuk pembatasan & blokir.
     */
    public function up(): void
    {
        Schema::create('news_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('news_post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('news_comments')->cascadeOnDelete();
            $table->foreignId('player_id')->nullable()->constrained()->nullOnDelete();
            $table->string('author_name', 16);
            $table->boolean('is_staff')->default(false);
            $table->text('body');
            $table->string('status', 20)->default('visible');
            $table->string('held_reason', 120)->nullable();
            $table->char('ip_hash', 64)->nullable()->index();
            $table->timestamps();

            $table->index(['news_post_id', 'status', 'parent_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_comments');
    }
};
