<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Server yang sudah memakai plugin sebelum data plugin dipisah per server. */
    private const LEGACY_SERVER_SLUG = 'evertalemc';

    /** @var array<string, string> key setting lama => kolom baru di tabel servers */
    private const SYNC_SETTINGS = [
        'minecraft_players_synced_at' => 'players_synced_at',
        'minecraft_ranks_synced_at' => 'ranks_synced_at',
    ];

    /**
     * Data plugin (snapshot status/ekonomi, pemain yang pernah join, waktu sinkron) dipisah per server,
     * dan tiap server punya secret plugin sendiri. Data lama dipindah ke EvertaleMC.
     */
    public function up(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->text('webbridge_secret')->nullable()->after('rules_updated_at');
            $table->text('webbridge_store_secret')->nullable()->after('webbridge_secret');
            $table->timestamp('players_synced_at')->nullable()->after('webbridge_store_secret');
            $table->timestamp('ranks_synced_at')->nullable()->after('players_synced_at');
        });

        $legacyServerId = DB::table('servers')->where('slug', self::LEGACY_SERVER_SLUG)->value('id');

        foreach (self::SYNC_SETTINGS as $settingKey => $column) {
            $timestamp = DB::table('settings')->where('key', $settingKey)->value('value');

            if ($legacyServerId !== null && is_numeric($timestamp)) {
                DB::table('servers')->where('id', $legacyServerId)->update([$column => Carbon::createFromTimestamp((int) $timestamp)]);
            }

            DB::table('settings')->where('key', $settingKey)->delete();
        }

        /** Snapshot hanya menyimpan kiriman terakhir; plugin mengirim ulang dalam 1–5 menit. */
        Schema::drop('webbridge_snapshots');

        Schema::create('webbridge_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->json('payload');
            $table->unsignedBigInteger('sent_at')->comment('timestamp dari plugin (epoch detik)');
            $table->timestamp('received_at');
            $table->unique(['server_id', 'type']);
        });

        Schema::table('minecraft_players', function (Blueprint $table) {
            $table->foreignId('server_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });

        if ($legacyServerId !== null) {
            DB::table('minecraft_players')->update(['server_id' => $legacyServerId]);
        }

        DB::table('minecraft_players')->whereNull('server_id')->delete();

        Schema::table('minecraft_players', function (Blueprint $table) {
            $table->dropUnique(['uuid']);
            $table->dropUnique(['name_lower']);
            $table->unique(['server_id', 'uuid']);
            $table->unique(['server_id', 'name_lower']);
            $table->index('uuid');
        });
    }

    public function down(): void
    {
        $legacyServerId = DB::table('servers')->where('slug', self::LEGACY_SERVER_SLUG)->value('id');

        DB::table('minecraft_players')->where('server_id', '!=', $legacyServerId)->delete();

        Schema::table('minecraft_players', function (Blueprint $table) {
            $table->dropForeign(['server_id']);
            $table->dropUnique(['server_id', 'uuid']);
            $table->dropUnique(['server_id', 'name_lower']);
            $table->dropIndex(['uuid']);
            $table->dropColumn('server_id');
        });

        Schema::table('minecraft_players', function (Blueprint $table) {
            $table->unique('uuid');
            $table->unique('name_lower');
        });

        Schema::drop('webbridge_snapshots');

        Schema::create('webbridge_snapshots', function (Blueprint $table) {
            $table->string('type', 20)->primary();
            $table->json('payload');
            $table->unsignedBigInteger('sent_at')->comment('timestamp dari plugin (epoch detik)');
            $table->timestamp('received_at');
        });

        $legacyServer = DB::table('servers')->where('id', $legacyServerId)->first();

        foreach (self::SYNC_SETTINGS as $settingKey => $column) {
            if ($legacyServer?->{$column} !== null) {
                DB::table('settings')->updateOrInsert(['key' => $settingKey], ['value' => (string) Carbon::parse($legacyServer->{$column})->getTimestamp()]);
            }
        }

        Schema::table('servers', function (Blueprint $table) {
            $table->dropColumn(['webbridge_secret', 'webbridge_store_secret', 'players_synced_at', 'ranks_synced_at']);
        });
    }
};
