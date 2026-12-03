<?php

namespace App\Services;

use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Support\Collection;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Compose le questionnaire présenté à un étudiant pour SA prochaine tentative (« série »).
 *
 * - Banque de questions : si questions_per_attempt (k) est inférieur au nombre de questions (N),
 *   on tire k questions par priorité pédagogique :
 *     1. jamais posées à cet étudiant,
 *     2. ratées lors de leur dernière apparition (non maîtrisées),
 *     3. déjà réussies.
 *   Les questions de la série précédente ne reviennent donc que si la banque est épuisée.
 * - k > N : on pose simplement toute la banque (pas d'erreur, pas de doublon).
 * - L'ordre des questions et des propositions change à chaque série.
 *
 * Le tirage est déterministe (graine = quiz + étudiant + numéro de série) : la page affichée et la
 * correction serveur retrouvent exactement les mêmes questions sans rien stocker. Le numéro de série
 * (= nombre de tentatives déjà soumises) est renvoyé avec les réponses : s'il ne correspond plus,
 * le questionnaire est périmé (voir QuizGradingService::grade).
 */
class QuizVariantService
{
    /** Tentatives récentes prises en compte pour juger de la maîtrise d'une question. */
    private const HISTORY_DEPTH = 20;

    /**
     * Numéro de la série à venir : 0 avant la première soumission, puis 1, 2…
     */
    public function seriesFor(Quiz $quiz, User $user): int
    {
        return QuizAttempt::query()
            ->where('user_id', $user->id)
            ->where('quiz_id', $quiz->id)
            ->count();
    }

    /**
     * @return Collection<int, Question>
     */
    public function questionsFor(Quiz $quiz, User $user): Collection
    {
        $quiz->loadMissing('questions.answers');
        $pool = $quiz->questions->values();

        $series = $this->seriesFor($quiz, $user);
        $randomizer = new Randomizer(new Mt19937(crc32("quiz:{$quiz->id}|user:{$user->id}|try:{$series}")));

        $limit = $this->limitFor($quiz);

        if ($limit < $pool->count()) {
            $outcomes = $this->lastOutcomes($quiz, $user);

            $unseen = $pool->reject(fn (Question $q): bool => array_key_exists((int) $q->id, $outcomes));
            $failed = $pool->filter(fn (Question $q): bool => ($outcomes[(int) $q->id] ?? null) === false);
            $mastered = $pool->filter(fn (Question $q): bool => ($outcomes[(int) $q->id] ?? null) === true);

            $pool = $this->shuffle($randomizer, $unseen)
                ->concat($this->shuffle($randomizer, $failed))
                ->concat($this->shuffle($randomizer, $mastered))
                ->take($limit);
        }

        return $this->shuffle($randomizer, $pool)
            ->map(function (Question $question) use ($randomizer): Question {
                $copy = clone $question;
                $copy->setRelation('answers', $this->shuffle($randomizer, $question->answers));

                return $copy;
            })
            ->values();
    }

    public function limitFor(Quiz $quiz): int
    {
        $total = $quiz->questions->count();
        $limit = (int) ($quiz->questions_per_attempt ?? 0);

        return $limit > 0 ? min($limit, $total) : $total;
    }

    /**
     * Résultat de la DERNIÈRE apparition de chaque question posée à l'étudiant.
     *
     * @return array<int, bool> question_id → réussie ?
     */
    private function lastOutcomes(Quiz $quiz, User $user): array
    {
        $attempts = QuizAttempt::query()
            ->where('user_id', $user->id)
            ->where('quiz_id', $quiz->id)
            ->latest('submitted_at')
            ->latest('id')
            ->limit(self::HISTORY_DEPTH)
            ->get(['id', 'breakdown']);

        $outcomes = [];
        foreach ($attempts as $attempt) {
            foreach ((array) $attempt->breakdown as $row) {
                $id = (int) ($row['question_id'] ?? 0);
                // Parcours du plus récent au plus ancien : le premier résultat rencontré est le dernier en date.
                if ($id > 0 && ! array_key_exists($id, $outcomes)) {
                    $outcomes[$id] = (bool) ($row['correct'] ?? false);
                }
            }
        }

        return $outcomes;
    }

    /**
     * @template T
     *
     * @param  Collection<int, T>  $items
     * @return Collection<int, T>
     */
    private function shuffle(Randomizer $randomizer, Collection $items): Collection
    {
        $values = $items->values()->all();

        return collect($values === [] ? [] : $randomizer->shuffleArray($values));
    }
}
