<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Illustration d'une question (schéma, carte, graphique…), ex. importée d'un document Word.
        Schema::table('questions', function (Blueprint $table) {
            $table->string('image_url', 2048)->nullable()->after('prompt');
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropColumn('image_url');
        });
    }
};
