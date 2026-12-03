<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pengantar halaman Rules dan kapan rules terakhir diubah (diperbarui setiap bagian ditambah/diubah/dihapus).
     */
    public function up(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->text('rules_intro')->nullable();
            $table->timestamp('rules_updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->dropColumn(['rules_intro', 'rules_updated_at']);
        });
    }
};
