<?php

namespace App\Services;

use App\Models\Course;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class CourseCertificateService
{
    /**
     * @return Collection<int, Course>
     */
    public function coursesForStudent(User $user): Collection
    {
        abort_unless($user->isStudent(), 403);

        return Course::query()
            ->visibleTo($user)
            ->published()
            ->with([
                'faculty:id,name',
                'option:id,name',
                'promotion:id,name',
                'chapters' => fn (HasMany $query) => $query->published()->with([
                    'progress' => fn (HasMany $progress) => $progress->where('user_id', $user->id),
                    'quiz.attempts' => fn (HasMany $attempts) => $attempts
                        ->where('user_id', $user->id)
                        ->where('passed', true),
                ]),
            ])
            ->orderBy('title')
            ->get()
            ->each(fn (Course $course) => $course->setAttribute(
                'certificate_eligible',
                $this->isEligible($course),
            ));
    }

    public function isEligible(Course $course): bool
    {
        $chapters = $course->chapters;
        if ($chapters->isEmpty()) {
            return false;
        }

        foreach ($chapters as $chapter) {
            $progress = $chapter->progress->first();
            $quiz = $chapter->quiz;

            if (
                $quiz === null
                || $progress?->completed_at === null
                || ! $quiz->attempts->isNotEmpty()
            ) {
                return false;
            }
        }

        return true;
    }
}
