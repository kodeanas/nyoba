<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Antrean pengiriman otomatis pesanan. Plugin menarik yang menunggu, menjalankan command, lalu melapor hasil.
     * Server mati = tidak ada yang menarik, jadi pesanan menunggu di sini.
     */
    public function up(): void
    {
        Schema::create('order_deliveries', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 40)->unique();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('player_uuid', 36)->nullable();
            $table->string('player_name', 64);
            $table->boolean('is_bedrock')->default(false);
            $table->json('commands');
            $table->boolean('requires_online')->default(false);
            $table->string('status', 20)->default('waiting');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->string('output', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_deliveries');
    }
};
