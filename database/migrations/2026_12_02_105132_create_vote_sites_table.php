<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Situs vote server (Minecraft-MP, MC Server List, dst.), per server. Diatur admin di menu "Vote Website".
     * vote_url boleh berisi {player} → diganti nickname pemain supaya langsung terisi di situs vote.
     */
    public function up(): void
    {
        Schema::create('vote_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('vote_url', 500);
            $table->string('description', 160)->nullable();
            $table->string('logo_path')->nullable();
            $table->unsignedSmallInteger('cooldown_hours')->default(24);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['server_id', 'is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vote_sites');
    }
};
