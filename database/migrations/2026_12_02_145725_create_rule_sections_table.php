<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bagian halaman Rules per server. type "rules" memakai kolom rules (JSON [{text, punishment}]),
     * type "text" memakai kolom body (Markdown). Diatur admin di menu "Rules".
     */
    public function up(): void
    {
        Schema::create('rule_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('title', 80);
            $table->string('type', 20)->default('rules');
            $table->json('rules')->nullable();
            $table->text('body')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['server_id', 'is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rule_sections');
    }
};
