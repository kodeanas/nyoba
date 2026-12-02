<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mutasi saldo Coin: setiap Coin masuk/keluar dicatat (top up, belanja, refund, pembatalan top up)
     * supaya saldo pemain bisa ditelusuri saat ada komplain.
     */
    public function up(): void
    {
        Schema::create('coin_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_id')->constrained()->restrictOnDelete();
            $table->integer('amount')->comment('Positif = masuk, negatif = keluar');
            $table->unsignedInteger('balance_after');
            $table->string('type', 20);
            $table->string('description', 200);
            $table->nullableMorphs('reference');
            $table->timestamps();

            $table->index(['player_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coin_transactions');
    }
};
