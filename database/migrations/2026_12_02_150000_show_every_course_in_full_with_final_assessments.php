<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Fin du mode « chapitre par chapitre » : tout cours s'affiche EN ENTIER (mode document), et se termine
 * par l'interrogation générale puis l'examen final.
 *
 * - courses.layout passe à « document » pour tous les cours (et devient la valeur par défaut) ;
 * - chaque cours reçoit les évaluations de fin de cours qui lui manquent, placées après tout son contenu,
 *   non publiées tant qu'elles n'ont pas de questions (aucun changement visible pour les étudiants).
 */
return new class extends Migration
{
    private const FINALS = [
        'interrogation' => ['Interrogation générale', 'Interrogation générale portant sur l’ensemble du cours. Elle s’ouvre quand tous les chapitres sont faits.'],
        'examen' => ['Examen final', 'Examen final du cours. Il s’ouvre après l’interrogation générale.'],
    ];

    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->string('layout', 20)->default('document')->change();
        });
        DB::table('courses')->update(['layout' => 'document']);

        $now = now();
        foreach (DB::table('courses')->pluck('id') as $courseId) {
            foreach (self::FINALS as $type => [$title, $intro]) {
                $exists = DB::table('chapters')->where('course_id', $courseId)->where('is_final', true)->where('final_type', $type)->exists();
                if ($exists) {
                    continue;
                }

                $position = ((int) DB::table('chapters')->where('course_id', $courseId)->max('position')) + 1;
                $slug = Str::slug($title);
                if (DB::table('chapters')->where('course_id', $courseId)->where('slug', $slug)->exists()) {
                    $slug .= '-'.$position;
                }

                DB::table('chapters')->insert([
                    'course_id' => $courseId,
                    'title' => $title,
                    'slug' => $slug,
                    'content' => '<p>'.e($intro).'</p>',
                    'position' => $position,
                    'is_published' => false,
                    'is_final' => true,
                    'final_type' => $type,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Les évaluations ajoutées restent (elles peuvent avoir reçu des questions entre-temps).
        Schema::table('courses', function (Blueprint $table) {
            $table->string('layout', 20)->default('chapters')->change();
        });
    }
};
