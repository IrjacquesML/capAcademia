<?php

namespace App\Services\Ai;

use App\Models\Chapter;
use Illuminate\Support\Str;

/**
 * Rédaction d'interrogations par l'IA à partir du contenu réel d'un chapitre.
 *
 * Toutes les questions sont normalisées et revalidées côté serveur : une sortie IA
 * n'est jamais enregistrée telle quelle.
 */
class AiQuizAuthor
{
    public const MAX_QUESTIONS = 20;

    public function __construct(private readonly AiGenerator $ai) {}

    public function isAvailable(): bool
    {
        return $this->ai->isConfigured();
    }

    /**
     * Interrogation officielle d'un chapitre, proposée au staff pour relecture.
     *
     * @return array{title: string, description: ?string, questions: list<array<string, mixed>>}
     */
    /**
     * @param  list<string>  $avoidPrompts  énoncés déjà utilisés ailleurs (l'examen ne recopie pas l'interrogation générale)
     */
    public function officialQuiz(Chapter $chapter, int $count = 10, string $difficulty = 'standard', bool $allowText = true, array $avoidPrompts = []): array
    {
        $count = $this->clampCount($count);
        $chapter->loadMissing('course.promotion', 'course.option', 'course.faculty');

        $prompt = $this->chapterContext($chapter)."\n\n"
            ."Rédige une interrogation officielle de {$count} questions sur ce chapitre.\n"
            .'Niveau de difficulté : '.$this->difficultyLabel($difficulty).".\n"
            .($allowText
                ? "Utilise majoritairement des QCM (type multiple_choice, 4 propositions, une seule bonne réponse). Tu peux ajouter au plus 2 questions à réponse courte (type text) dont la réponse tient en un ou deux mots, avec toutes les variantes acceptables.\n"
                : "Utilise uniquement des QCM (type multiple_choice, 4 propositions, une seule bonne réponse).\n")
            .'Couvre l’ensemble des notions importantes du chapitre, du rappel de connaissances à l’application.'
            .($avoidPrompts === [] ? '' : "\n\nNe reprends pas ces questions déjà posées (ni leur reformulation proche) :\n- "
                .implode("\n- ", array_map(fn (string $p): string => Str::limit($p, 200), array_slice($avoidPrompts, 0, 40))));

        $data = $this->ai->json($this->systemPrompt(), $prompt, $this->schema(), 16000);

        return $this->normalize($data, $count, $allowText);
    }

    /**
     * Questionnaire de reprise personnalisé : nouvelles questions, axées sur les points faibles de l'étudiant.
     *
     * @param  list<string>  $weakPoints  énoncés des questions manquées lors de la dernière tentative
     * @param  list<string>  $avoidPrompts  énoncés déjà vus (à ne pas réutiliser tels quels)
     * @return array{title: string, description: ?string, questions: list<array<string, mixed>>}
     */
    public function practiceQuiz(Chapter $chapter, int $count, array $weakPoints = [], array $avoidPrompts = []): array
    {
        $count = $this->clampCount($count);
        $chapter->loadMissing('course.promotion', 'course.option', 'course.faculty');

        $prompt = $this->chapterContext($chapter)."\n\n"
            ."Un étudiant reprend ce chapitre. Rédige un NOUVEAU questionnaire de {$count} QCM (type multiple_choice, 4 propositions, une seule bonne réponse) pour vérifier qu’il a vraiment compris.\n"
            ."Chaque question doit comporter une explication pédagogique courte de la bonne réponse.\n";

        if ($weakPoints !== []) {
            $prompt .= "\nL’étudiant s’est trompé sur les notions suivantes lors de sa dernière tentative ; consacre-leur au moins la moitié des questions, sous un angle différent :\n"
                .collect($weakPoints)->take(15)->map(fn (string $p): string => '- '.Str::limit($p, 300))->implode("\n")."\n";
        }

        if ($avoidPrompts !== []) {
            $prompt .= "\nNe reprends pas mot pour mot ces questions déjà posées :\n"
                .collect($avoidPrompts)->take(30)->map(fn (string $p): string => '- '.Str::limit($p, 200))->implode("\n")."\n";
        }

        $data = $this->ai->json($this->systemPrompt(), $prompt, $this->schema(), 16000, 'low');

        return $this->normalize($data, $count, allowText: false);
    }

    /**
     * Convertit un questionnaire normalisé au format du formulaire staff (admin/quizzes/form).
     *
     * @param  list<array<string, mixed>>  $questions
     * @return list<array<string, mixed>>
     */
    public function toAdminFormRows(array $questions): array
    {
        return array_map(function (array $q): array {
            $choices = $q['choices'];
            while (count($choices) < 4) {
                $choices[] = '';
            }

            return [
                'prompt' => $q['prompt'],
                'type' => $q['type'],
                'points' => $q['points'],
                'choices' => $q['type'] === 'multiple_choice' ? $choices : ['', '', '', ''],
                'correct' => (string) $q['correct_index'],
                'accepted_text' => implode("\n", $q['accepted_answers']),
            ];
        }, $questions);
    }

    public function systemPrompt(): string
    {
        return <<<'TXT'
Tu es un concepteur pédagogique universitaire expérimenté pour la plateforme CapAcademia.
Tu rédiges en français académique clair, sans fautes, adapté au niveau d'études indiqué.
Règles pour les questions :
- chaque question porte sur le contenu fourni ; n'invente pas de faits absents du chapitre ;
- un énoncé autonome et sans ambiguïté, une seule bonne réponse ;
- des distracteurs plausibles, de longueur comparable à la bonne réponse, sans « toutes les réponses » ni « aucune » ;
- varie la position de la bonne réponse ;
- l'explication justifie la bonne réponse en une ou deux phrases.
TXT;
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'title' => ['type' => 'string', 'description' => 'Titre court de l’interrogation'],
                'description' => ['type' => 'string', 'description' => 'Consigne pour l’étudiant (une phrase)'],
                'questions' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'prompt' => ['type' => 'string'],
                            'type' => ['type' => 'string', 'enum' => ['multiple_choice', 'text']],
                            'choices' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => '4 propositions pour un QCM, vide pour une question à réponse courte'],
                            'correct_index' => ['type' => 'integer', 'description' => 'Indice (0-3) de la bonne proposition ; 0 pour une question à réponse courte'],
                            'accepted_answers' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Réponses acceptées pour une question à réponse courte, vide pour un QCM'],
                            'points' => ['type' => 'integer', 'description' => 'Barème entre 1 et 5'],
                            'explanation' => ['type' => 'string'],
                        ],
                        'required' => ['prompt', 'type', 'choices', 'correct_index', 'accepted_answers', 'points', 'explanation'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['title', 'description', 'questions'],
            'additionalProperties' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, description: ?string, questions: list<array<string, mixed>>}
     */
    public function normalize(array $data, int $max, bool $allowText = true): array
    {
        $questions = [];

        foreach ((array) ($data['questions'] ?? []) as $raw) {
            if (! is_array($raw)) {
                continue;
            }

            $prompt = Str::limit(trim(strip_tags((string) ($raw['prompt'] ?? ''))), 1900, '…');
            if ($prompt === '') {
                continue;
            }

            $type = ($raw['type'] ?? '') === 'text' && $allowText ? 'text' : 'multiple_choice';
            $points = max(1, min(5, (int) ($raw['points'] ?? 1)));
            $explanation = Str::limit(trim(strip_tags((string) ($raw['explanation'] ?? ''))), 1000, '…');

            if ($type === 'text') {
                $accepted = collect((array) ($raw['accepted_answers'] ?? []))
                    ->map(fn (mixed $a): string => Str::limit(trim(strip_tags((string) $a)), 250, ''))
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();

                if ($accepted === []) {
                    continue;
                }

                $questions[] = [
                    'prompt' => $prompt,
                    'type' => 'text',
                    'points' => $points,
                    'choices' => [],
                    'correct_index' => 0,
                    'accepted_answers' => $accepted,
                    'explanation' => $explanation,
                ];

                continue;
            }

            $rawChoices = array_values((array) ($raw['choices'] ?? []));
            $correctIndex = (int) ($raw['correct_index'] ?? -1);
            $correctLabel = isset($rawChoices[$correctIndex]) ? trim(strip_tags((string) $rawChoices[$correctIndex])) : '';

            $choices = collect($rawChoices)
                ->map(fn (mixed $c): string => Str::limit(trim(strip_tags((string) $c)), 450, '…'))
                ->filter()
                ->unique()
                ->take(6)
                ->values()
                ->all();

            $newIndex = array_search(Str::limit($correctLabel, 450, '…'), $choices, true);

            if (count($choices) < 2 || $correctLabel === '' || $newIndex === false) {
                continue;
            }

            $questions[] = [
                'prompt' => $prompt,
                'type' => 'multiple_choice',
                'points' => $points,
                'choices' => $choices,
                'correct_index' => (int) $newIndex,
                'accepted_answers' => [],
                'explanation' => $explanation,
            ];

            if (count($questions) >= $max) {
                break;
            }
        }

        if ($questions === []) {
            throw AiGenerationException::invalidResponse();
        }

        return [
            'title' => Str::limit(trim(strip_tags((string) ($data['title'] ?? ''))), 200, '') ?: 'Interrogation',
            'description' => Str::limit(trim(strip_tags((string) ($data['description'] ?? ''))), 1500, '…') ?: null,
            'questions' => array_slice($questions, 0, $max),
        ];
    }

    private function chapterContext(Chapter $chapter): string
    {
        $course = $chapter->course;

        if ($chapter->is_final) {
            return $this->courseContext($chapter);
        }

        $content = $this->plainText((string) $chapter->content);

        return "Cours : {$course?->title}\n"
            .'Filière : '.($course?->faculty?->name ?? '—').' / '.($course?->option?->name ?? '—')
            .' — niveau '.($course?->promotion?->name ?? '—')."\n"
            ."Chapitre {$chapter->position} : {$chapter->title}\n\n"
            ."<contenu_du_chapitre>\n".Str::limit($content, 60000, "\n[…]")."\n</contenu_du_chapitre>";
    }

    /**
     * Interrogation générale : le contexte est l'ensemble du cours. La limite de 60 000 caractères
     * est répartie entre les chapitres pour que chacun soit représenté, pas seulement les premiers.
     */
    private function courseContext(Chapter $final): string
    {
        $course = $final->course;
        $chapters = $course->chapters()->published()->where('is_final', false)->get(['title', 'content']);
        $budget = max(800, intdiv(60000, max(1, $chapters->count())));

        $text = $chapters
            ->map(fn (Chapter $c): string => "## {$c->title}\n".Str::limit($this->plainText((string) $c->content), $budget, ' […]'))
            ->implode("\n\n");

        return "Cours : {$course->title}\n"
            .'Filière : '.($course->faculty?->name ?? '—').' / '.($course->option?->name ?? '—')
            .' — niveau '.($course->promotion?->name ?? '—')."\n"
            ."Interrogation générale : elle porte sur l’ENSEMBLE du cours ; répartis les questions entre tous les chapitres.\n\n"
            ."<contenu_du_chapitre>\n{$text}\n</contenu_du_chapitre>";
    }

    private function plainText(string $html): string
    {
        $content = trim(html_entity_decode(strip_tags(
            preg_replace('/<(br|\/p|\/li|\/h[1-6]|\/tr)>/i', "$0\n", $html) ?? ''
        ), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return preg_replace("/\n{3,}/", "\n\n", $content) ?? $content;
    }

    private function difficultyLabel(string $difficulty): string
    {
        return match ($difficulty) {
            'facile' => 'facile (vérification des notions essentielles)',
            'difficile' => 'difficile (analyse, application et cas pratiques)',
            default => 'standard (équilibre entre connaissances et compréhension)',
        };
    }

    private function clampCount(int $count): int
    {
        return max(1, min(self::MAX_QUESTIONS, $count));
    }
}
