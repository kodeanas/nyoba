<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Profil server yang bisa diubah di Global Setting: tagline & subjudul hero, deskripsi footer, port Bedrock, versi.
     */
    public function up(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->string('tagline', 120)->nullable()->after('modes');
            $table->string('subtitle', 200)->nullable()->after('tagline');
            $table->string('description', 500)->nullable()->after('subtitle');
            $table->unsignedInteger('bedrock_port')->nullable()->after('address');
            $table->string('versions', 40)->nullable()->after('bedrock_port');
        });
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->dropColumn(['tagline', 'subtitle', 'description', 'bedrock_port', 'versions']);
        });
    }
};
