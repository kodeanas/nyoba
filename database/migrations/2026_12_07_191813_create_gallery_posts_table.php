<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Postingan gallery per server. published_at null = draft, di masa depan = terjadwal.
     * comments_close_at: null = komentar selalu dibuka, lewat dari waktu ini = komentar ditutup.
     */
    public function up(): void
    {
        Schema::create('gallery_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->foreignId('gallery_album_id')->nullable()->constrained()->nullOnDelete();
            $table->text('caption');
            $table->string('builder_name', 16)->nullable();
            $table->boolean('is_pinned')->default(false);
            $table->timestamp('comments_close_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['server_id', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gallery_posts');
    }
};
