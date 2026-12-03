<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pemain yang pernah join EvertaleMC, dikirim plugin (kiriman status & sinkron penuh "players").
     * Satu UUID = satu baris. name_lower null = nama sudah dipakai UUID lain (ganti nick).
     */
    public function up(): void
    {
        Schema::create('minecraft_players', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 36)->unique();
            $table->string('name', 64);
            $table->string('name_lower', 64)->nullable()->unique();
            $table->boolean('is_bedrock')->default(false);
            $table->timestamp('first_join_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('minecraft_players');
    }
};
