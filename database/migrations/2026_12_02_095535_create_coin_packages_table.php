<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Paket top up Coin (dibeli pakai Rupiah lewat Midtrans). Global: dompet Coin dipakai di semua server. Tanpa bonus.
     */
    public function up(): void
    {
        Schema::create('coin_packages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->unsignedInteger('coin_amount');
            $table->unsignedInteger('price')->comment('Rupiah');
            $table->string('badge', 30)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coin_packages');
    }
};
