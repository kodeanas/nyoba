<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Grup LuckPerms permanen pemain dari plugin (untuk upgrade rank). Null = belum pernah dilaporkan.
     */
    public function up(): void
    {
        Schema::table('minecraft_players', function (Blueprint $table) {
            $table->json('permanent_groups')->nullable()->after('is_bedrock');
            $table->timestamp('groups_reported_at')->nullable()->after('permanent_groups');
        });
    }

    public function down(): void
    {
        Schema::table('minecraft_players', function (Blueprint $table) {
            $table->dropColumn(['permanent_groups', 'groups_reported_at']);
        });
    }
};
