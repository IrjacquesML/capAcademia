<?php

namespace App\Support;

use App\Models\Course;
use App\Models\Faculty;
use App\Models\Option;
use Illuminate\Database\Eloquent\Collection;

/**
 * Choix proposés dans la sélection en cascade Faculté → Option → Niveau :
 * uniquement les classes qui ont au moins un cours publié.
 */
class AcademicChoices
{
    /**
     * @return array{faculties: Collection<int, Faculty>, optionsJson: \Illuminate\Support\Collection, promotionsJson: \Illuminate\Support\Collection}
     */
    public static function forCascade(): array
    {
        $faculties = Faculty::query()
            ->whereHas('courses', fn ($query) => $query->published())
            ->with([
                'options' => fn ($query) => $query
                    ->whereHas('courses', fn ($query) => $query->published())
                    ->select(['id', 'faculty_id', 'name']),
            ])
            ->orderBy('name')
            ->get();

        $promotionsJson = Course::query()
            ->published()
            ->with('promotion:id,name')
            ->get(['faculty_id', 'option_id', 'promotion_id'])
            ->groupBy('faculty_id')
            ->map(fn ($facultyCourses) => $facultyCourses
                ->groupBy('option_id')
                ->map(fn ($optionCourses) => $optionCourses
                    ->unique('promotion_id')
                    ->map(fn (Course $course) => [
                        'id' => $course->promotion->id,
                        'name' => $course->promotion->name,
                    ])
                    ->values()));

        $optionsJson = $faculties->mapWithKeys(
            fn (Faculty $faculty) => [
                $faculty->id => $faculty->options->map(fn (Option $option) => [
                    'id' => $option->id,
                    'name' => $option->name,
                ])->values(),
            ],
        );

        return compact('faculties', 'optionsJson', 'promotionsJson');
    }

    /**
     * Vrai si la classe a au moins un cours publié (sinon l'étudiant n'y verrait rien).
     */
    public static function hasPublishedCourse(int $facultyId, int $optionId, int $promotionId): bool
    {
        return Course::query()
            ->published()
            ->where('faculty_id', $facultyId)
            ->where('option_id', $optionId)
            ->where('promotion_id', $promotionId)
            ->exists();
    }
}
