<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pemain store = dompet Coin. 1 nickname = 1 dompet, berlaku di semua server.
     */
    public function up(): void
    {
        Schema::create('players', function (Blueprint $table) {
            $table->id();
            $table->string('name', 32)->unique();
            $table->string('edition', 10)->comment('java | bedrock, edisi terakhir yang dipakai masuk');
            $table->unsignedInteger('coin_balance')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('players');
    }
};
