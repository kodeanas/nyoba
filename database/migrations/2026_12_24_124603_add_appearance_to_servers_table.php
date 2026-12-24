<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tampilan website per server: warna utama, background hero (gambar / video), kegelapan overlay hero, dan ikon kecil.
     * Semua kosong = tampilan bawaan Evertale.
     */
    public function up(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->string('theme_color', 7)->nullable()->after('accent_color');
            $table->string('icon_path')->nullable()->after('logo_path');
            $table->string('hero_image_path')->nullable()->after('icon_path');
            $table->string('hero_video_path')->nullable()->after('hero_image_path');
            $table->unsignedTinyInteger('hero_overlay')->default(55)->after('hero_video_path');
        });
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->dropColumn(['theme_color', 'icon_path', 'hero_image_path', 'hero_video_path', 'hero_overlay']);
        });
    }
};
