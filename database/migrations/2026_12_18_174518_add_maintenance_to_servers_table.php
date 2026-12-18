<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Maintenance per server: halaman publik server menampilkan halaman maintenance (admin yang login tetap bisa melihat).
     */
    public function up(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->boolean('is_maintenance')->default(false)->after('is_hidden');
            $table->string('maintenance_message', 300)->nullable()->after('is_maintenance');
            $table->string('maintenance_until', 60)->nullable()->after('maintenance_message');
        });
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->dropColumn(['is_maintenance', 'maintenance_message', 'maintenance_until']);
        });
    }
};
