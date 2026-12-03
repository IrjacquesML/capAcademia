<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Évaluations de fin de cours (chapters.is_final = true) : leur type.
 *   - « interrogation » : interrogation générale, ouverte quand tous les chapitres sont faits ;
 *   - « examen »        : examen final, en tout dernier, ouvert après l'interrogation générale.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chapters', function (Blueprint $table) {
            $table->string('final_type', 20)->nullable()->after('is_final');
        });

        // Les évaluations finales déjà créées sont des interrogations générales.
        DB::table('chapters')->where('is_final', true)->update(['final_type' => 'interrogation']);
    }

    public function down(): void
    {
        Schema::table('chapters', function (Blueprint $table) {
            $table->dropColumn('final_type');
        });
    }
};
