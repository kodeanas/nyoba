<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Snapshot terakhir kiriman plugin EvertaleWebStatistic: satu baris per tipe (status, economy).
     */
    public function up(): void
    {
        Schema::create('webbridge_snapshots', function (Blueprint $table) {
            $table->string('type', 20)->primary();
            $table->json('payload');
            $table->unsignedBigInteger('sent_at')->comment('timestamp dari plugin (epoch detik)');
            $table->timestamp('received_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webbridge_snapshots');
    }
};
