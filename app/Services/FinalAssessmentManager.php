<?php

namespace App\Services;

use App\Models\Chapter;
use App\Models\Course;
use App\Support\FinalAssessments;
use App\Support\UniqueSlug;

/**
 * Place les évaluations de fin de cours (interrogation générale, puis examen final) APRÈS tout le contenu.
 * Chaque cours en a une de chaque ; tant qu'une évaluation n'a pas de questions, elle reste non publiée
 * (invisible des étudiants).
 */
class FinalAssessmentManager
{
    /**
     * Crée les évaluations manquantes du cours, dans l'ordre de passage.
     *
     * @return list<Chapter> évaluations créées
     */
    public function ensure(Course $course): array
    {
        $created = [];
        foreach (array_keys(FinalAssessments::TYPES) as $type) {
            if (! $course->chapters()->where('is_final', true)->where('final_type', $type)->exists()) {
                $created[] = $this->create($course, $type);
            }
        }

        return $created;
    }

    /**
     * Ajoute une évaluation à sa place (l'interrogation avant l'examen), ou renvoie celle qui existe.
     */
    public function create(Course $course, string $type): Chapter
    {
        $existing = $course->chapters()->where('is_final', true)->where('final_type', $type)->first();
        if ($existing !== null) {
            return $existing;
        }

        $order = array_flip(array_keys(FinalAssessments::TYPES));
        // Première évaluation existante qui doit venir APRÈS celle-ci : on se place devant elle.
        $before = $course->chapters()->where('is_final', true)->orderBy('position')->get()
            ->first(fn (Chapter $c): bool => ($order[$c->final_type] ?? 0) > $order[$type]);
        $position = $before !== null
            ? $this->makeRoomAt($course, $before->position)
            : ((int) $course->chapters()->max('position')) + 1;

        $definition = FinalAssessments::TYPES[$type];

        return Chapter::query()->create([
            'course_id' => $course->id,
            'title' => $definition['title'],
            'slug' => UniqueSlug::make(Chapter::class, $definition['title'], ['course_id' => $course->id], fallback: $type),
            'content' => '<p>'.e($definition['intro']).'</p>',
            'position' => $position,
            'is_published' => false,
            'is_final' => true,
            'final_type' => $type,
        ]);
    }

    /**
     * Place libre pour un nouveau chapitre de CONTENU : juste avant les évaluations finales.
     */
    public function contentPosition(Course $course): int
    {
        $firstFinal = $course->chapters()->where('is_final', true)->min('position');

        return $firstFinal !== null
            ? $this->makeRoomAt($course, (int) $firstFinal)
            : ((int) $course->chapters()->max('position')) + 1;
    }

    /**
     * Décale d'un cran les chapitres placés à partir de $position (du dernier au premier, pour respecter
     * l'unicité course_id + position) et renvoie la place libérée.
     */
    public function makeRoomAt(Course $course, int $position): int
    {
        $course->chapters()->where('position', '>=', $position)->reorder()->orderByDesc('position')->get()
            ->each(fn (Chapter $chapter) => $chapter->update(['position' => $chapter->position + 1]));

        return $position;
    }
}
