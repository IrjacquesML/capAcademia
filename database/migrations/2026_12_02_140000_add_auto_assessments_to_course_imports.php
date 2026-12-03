<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Choix fait à l'envoi du fichier : créer automatiquement (IA) l'interrogation générale et l'examen final.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('course_imports', function (Blueprint $table) {
            $table->boolean('auto_assessments')->default(true)->after('publish');
        });
    }

    public function down(): void
    {
        Schema::table('course_imports', function (Blueprint $table) {
            $table->dropColumn('auto_assessments');
        });
    }
};
