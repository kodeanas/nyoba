<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Album gallery per server (mis. Spawn, Event, Build Pemain). Dipakai sebagai filter di halaman Gallery.
     */
    public function up(): void
    {
        Schema::create('gallery_albums', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->string('slug', 60);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['server_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gallery_albums');
    }
};
