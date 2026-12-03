<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dompet Coin dihubungkan ke UUID pemain di server saat nickname lolos pengecekan,
     * supaya saldo ikut walau penulisan nickname berubah.
     */
    public function up(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->string('minecraft_uuid', 36)->nullable()->unique()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->dropUnique(['minecraft_uuid']);
            $table->dropColumn('minecraft_uuid');
        });
    }
};
