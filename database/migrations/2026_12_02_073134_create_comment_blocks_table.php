<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Blokir komentar per nickname (huruf kecil) atau per IP (hash).
     */
    public function up(): void
    {
        Schema::create('comment_blocks', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->string('value', 64);
            $table->string('label', 60)->nullable();
            $table->string('reason', 200)->nullable();
            $table->timestamps();

            $table->unique(['type', 'value']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comment_blocks');
    }
};
