<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Laporan komentar oleh pemain. 1 pemain = 1 laporan per komentar.
     */
    public function up(): void
    {
        Schema::create('news_comment_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('news_comment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('player_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['news_comment_id', 'player_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_comment_reports');
    }
};
