<?php

namespace Tests\Fakes;

use App\Services\Ai\AiGenerationException;
use App\Services\Ai\AiGenerator;

/**
 * IA factice et déterministe : répond selon le schéma demandé.
 */
class FakeAiGenerator implements AiGenerator
{
    /** @var list<array{system: string, prompt: string}> */
    public array $calls = [];

    public bool $fail = false;

    /** Simule un fournisseur saturé (erreur passagère). */
    public bool $overloaded = false;

    public function __construct(public bool $configured = true) {}

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function json(string $system, string $prompt, array $schema, int $maxTokens = 16000, ?string $effort = null): array
    {
        $this->calls[] = compact('system', 'prompt');

        if ($this->fail) {
            throw AiGenerationException::unavailable();
        }

        if ($this->overloaded) {
            throw AiGenerationException::overloaded();
        }

        $keys = array_keys($schema['properties'] ?? []);

        if (in_array('questions', $keys, true)) {
            return [
                'title' => 'Interrogation IA',
                'description' => 'Choisissez la bonne réponse.',
                'questions' => [
                    [
                        'prompt' => 'Quelle est la capitale du Sénégal ?',
                        'type' => 'multiple_choice',
                        'choices' => ['Thiès', 'Dakar', 'Saint-Louis', 'Ziguinchor'],
                        'correct_index' => 1,
                        'accepted_answers' => [],
                        'points' => 2,
                        'explanation' => 'Dakar est la capitale depuis 1960.',
                    ],
                    [
                        'prompt' => 'Combien font 2 + 2 ?',
                        'type' => 'multiple_choice',
                        'choices' => ['3', '4', '5', '22'],
                        'correct_index' => 1,
                        'accepted_answers' => [],
                        'points' => 1,
                        'explanation' => 'Addition simple.',
                    ],
                    [
                        // Question invalide : la bonne réponse n'existe pas, elle doit être écartée.
                        'prompt' => 'Question cassée',
                        'type' => 'multiple_choice',
                        'choices' => ['A', 'B'],
                        'correct_index' => 7,
                        'accepted_answers' => [],
                        'points' => 1,
                        'explanation' => '',
                    ],
                ],
            ];
        }

        if (in_array('chapters', $keys, true)) {
            // Respecte le nombre de chapitres demandé dans la consigne (« exactement N chapitres »).
            $count = preg_match('/exactement (\d+) chapitres/', $prompt, $m) ? (int) $m[1] : 2;
            $titles = ['Les bases', 'Approfondissement'];

            return [
                'description_html' => '<p>Un cours <strong>généré</strong>.</p><script>alert(1)</script>',
                'chapters' => array_map(fn (int $i): array => [
                    'title' => $titles[$i] ?? 'Chapitre '.($i + 1),
                    'summary' => 'Notions du chapitre '.($i + 1).'.',
                ], range(0, $count - 1)),
            ];
        }

        if (in_array('content_html', $keys, true)) {
            return ['content_html' => '<h2>Introduction</h2><p>Contenu rédigé par l’IA.</p><script>alert(1)</script>'];
        }

        if (in_array('appreciation', $keys, true)) {
            return ['appreciation' => 'Un parcours remarquable, mené avec rigueur et persévérance.'];
        }

        throw AiGenerationException::invalidResponse();
    }
}
