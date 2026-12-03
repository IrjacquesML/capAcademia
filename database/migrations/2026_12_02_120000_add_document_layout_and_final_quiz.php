<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - courses.layout : « chapters » (une page par chapitre, progression pas à pas — comportement historique)
 *   ou « document » (le cours se lit d'un seul tenant, tel qu'il est présenté dans le fichier importé).
 * - chapters.is_final : chapitre spécial « Interrogation générale », toujours placé à la fin du cours.
 *   Il porte l'interrogation générale (banque de questions, tirage, correction : mêmes mécanismes que
 *   les interrogations de chapitre) et ne s'ouvre qu'une fois tout le cours fait.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->string('layout', 20)->default('chapters')->after('is_published');
        });

        Schema::table('chapters', function (Blueprint $table) {
            $table->boolean('is_final')->default(false)->after('is_published');
        });
    }

    public function down(): void
    {
        Schema::table('chapters', function (Blueprint $table) {
            $table->dropColumn('is_final');
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn('layout');
        });
    }
};
