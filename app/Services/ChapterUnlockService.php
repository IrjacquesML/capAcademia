<?php

namespace App\Services;

use App\Models\Chapter;
use App\Models\ChapterProgress;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Support\Collection;

class ChapterUnlockService
{
    /**
     * Règles d'accès d'un étudiant (le cours s'affiche en entier, plus de progression chapitre par chapitre) :
     *  - tout le CONTENU publié est lisible d'emblée ;
     *  - les évaluations de fin de cours s'ouvrent quand tout ce qui les précède est fait
     *    (chapitres lus ou évalués, puis l'interrogation générale pour l'examen).
     */
    public function isUnlocked(User $user, Chapter $chapter): bool
    {
        if (! $user->isStudent()) {
            return true;
        }

        if (! $chapter->is_published) {
            return false;
        }

        return ! $chapter->is_final || $this->everythingBeforeDone($user, $chapter);
    }

    /**
     * @param  Collection<int, Chapter>  $chapters  chapitres publiés du cours, dans l'ordre
     * @return Collection<int, Chapter>
     */
    public function decorate(User $user, Collection $chapters): Collection
    {
        $allDone = true;

        foreach ($chapters as $chapter) {
            if (! $user->isStudent()) {
                $chapter->setAttribute('is_unlocked', true);

                continue;
            }

            $met = $this->previousRequirementMet($user, $chapter);
            // Contenu : toujours ouvert. Évaluation finale : ouverte quand tout ce qui précède est fait.
            $chapter->setAttribute('is_unlocked', ! $chapter->is_final || $allDone);
            $chapter->setAttribute('is_done', $met);
            $allDone = $allDone && $met;
        }

        return $chapters;
    }

    public function previousPublished(Chapter $chapter): ?Chapter
    {
        return Chapter::query()
            ->published()
            ->where('course_id', $chapter->course_id)
            ->where('position', '<', $chapter->position)
            ->orderByDesc('position')
            ->first();
    }

    public function nextPublished(Chapter $chapter): ?Chapter
    {
        return Chapter::query()
            ->published()
            ->where('course_id', $chapter->course_id)
            ->where('position', '>', $chapter->position)
            ->orderBy('position')
            ->first();
    }

    /**
     * Tout ce qui précède ce chapitre dans le cours (chapitres publiés, puis évaluations de fin de
     * cours déjà passées) est-il fait ? Règle d'ouverture de l'interrogation générale et de l'examen.
     */
    public function everythingBeforeDone(User $user, Chapter $chapter): bool
    {
        return Chapter::query()
            ->published()
            ->where('course_id', $chapter->course_id)
            ->where('position', '<', $chapter->position)
            ->get()
            ->every(fn (Chapter $previous): bool => $this->previousRequirementMet($user, $previous));
    }

    /**
     * Un chapitre de CONTENU est fait dès qu'il a été lu (affiché à l'écran) ou que son interrogation a
     * été envoyée. Une évaluation de fin de cours (interrogation générale) est faite quand elle a été soumise.
     */
    public function previousRequirementMet(User $user, Chapter $chapter): bool
    {
        $chapter->loadMissing('quiz');

        if (! $chapter->is_final && $this->hasBeenRead($user, $chapter)) {
            return true;
        }

        if ($chapter->quiz === null) {
            return false;
        }

        if ($chapter->quiz->relationLoaded('attempts')) {
            return $chapter->quiz->attempts->isNotEmpty();
        }

        return QuizAttempt::query()
            ->where('user_id', $user->id)
            ->where('quiz_id', $chapter->quiz->id)
            ->exists();
    }

    private function hasBeenRead(User $user, Chapter $chapter): bool
    {
        if ($chapter->relationLoaded('progress')) {
            return $chapter->progress->contains(
                fn (ChapterProgress $progress): bool => (int) $progress->user_id === (int) $user->id && $progress->read_at !== null,
            );
        }

        return ChapterProgress::query()
            ->where('user_id', $user->id)
            ->where('chapter_id', $chapter->id)
            ->whereNotNull('read_at')
            ->exists();
    }
}
