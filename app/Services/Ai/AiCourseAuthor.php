<?php

namespace App\Services\Ai;

use Illuminate\Support\Str;

/**
 * Rédaction de cours par l'IA : d'abord un plan, puis chaque chapitre (contenu HTML + interrogation).
 * Découper en plusieurs appels garde chaque réponse courte et fiable.
 */
class AiCourseAuthor
{
    /** Rédigés un par un : un long cours prend du temps (1 à 2 min par chapitre) et des requêtes IA. */
    public const MAX_CHAPTERS = 30;

    public function __construct(
        private readonly AiGenerator $ai,
        private readonly AiQuizAuthor $quizzes,
    ) {}

    /**
     * @param  array{title: string, level: string, field: string, objectives: ?string, chapters: int}  $brief
     * @return array{description_html: string, chapters: list<array{title: string, summary: string}>}
     */
    public function plan(array $brief): array
    {
        $count = max(1, min(self::MAX_CHAPTERS, $brief['chapters']));

        $prompt = $this->briefText($brief)."\n\n"
            ."Propose le plan de ce cours en exactement {$count} chapitres progressifs.\n"
            ."Pour chaque chapitre : un titre précis et un résumé (3 à 5 phrases) des notions à couvrir.\n"
            .'Rédige aussi la description du cours en HTML simple (<p>, <ul>, <li>, <strong>) : présentation, objectifs d’apprentissage et prérequis.';

        $data = $this->ai->json($this->systemPrompt(), $prompt, [
            'type' => 'object',
            'properties' => [
                'description_html' => ['type' => 'string'],
                'chapters' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'title' => ['type' => 'string'],
                            'summary' => ['type' => 'string'],
                        ],
                        'required' => ['title', 'summary'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['description_html', 'chapters'],
            'additionalProperties' => false,
        ], 4000 + 600 * $count);

        $chapters = collect((array) ($data['chapters'] ?? []))
            ->filter(fn (mixed $c): bool => is_array($c) && trim((string) ($c['title'] ?? '')) !== '')
            ->map(fn (array $c): array => [
                'title' => Str::limit(trim(strip_tags((string) $c['title'])), 200, ''),
                'summary' => Str::limit(trim(strip_tags((string) ($c['summary'] ?? ''))), 2000, '…'),
            ])
            ->take($count)
            ->values()
            ->all();

        if ($chapters === []) {
            throw AiGenerationException::invalidResponse();
        }

        return [
            'description_html' => (string) ($data['description_html'] ?? ''),
            'chapters' => $chapters,
        ];
    }

    /**
     * @param  array{title: string, level: string, field: string, objectives: ?string, chapters: int}  $brief
     * @param  list<array{title: string, summary: string}>  $outline
     */
    public function writeChapter(array $brief, array $outline, int $index): string
    {
        $chapter = $outline[$index];
        $plan = collect($outline)
            ->map(fn (array $c, int $i): string => ($i + 1).'. '.$c['title'])
            ->implode("\n");

        $prompt = $this->briefText($brief)."\n\n"
            ."Plan complet du cours :\n{$plan}\n\n"
            .'Rédige intégralement le chapitre '.($index + 1)." : « {$chapter['title']} ».\n"
            ."Notions à couvrir : {$chapter['summary']}\n\n"
            ."Exigences :\n"
            ."- 1 200 à 2 000 mots, en HTML simple : <h2>, <h3>, <p>, <ul>, <ol>, <li>, <strong>, <em>, <table>, <tr>, <th>, <td>, <blockquote> ;\n"
            ."- pas de titre <h1> (le titre du chapitre est affiché séparément), pas de style, pas de script, pas d’image ;\n"
            ."- structure : introduction, sections explicatives, au moins un exemple concret ou exercice corrigé, encadré « À retenir » (en <blockquote>) ;\n"
            ."- ne répète pas le contenu des autres chapitres du plan ;\n"
            .'- n’invente pas de références bibliographiques, de chiffres ou de citations précises que tu ne peux pas garantir.';

        $data = $this->ai->json($this->systemPrompt(), $prompt, [
            'type' => 'object',
            'properties' => [
                'content_html' => ['type' => 'string'],
            ],
            'required' => ['content_html'],
            'additionalProperties' => false,
        ], 16000);

        $html = trim((string) ($data['content_html'] ?? ''));
        if ($html === '') {
            throw AiGenerationException::invalidResponse();
        }

        return $html;
    }

    public function quizzes(): AiQuizAuthor
    {
        return $this->quizzes;
    }

    private function systemPrompt(): string
    {
        return <<<'TXT'
Tu es un enseignant-concepteur universitaire de haut niveau pour la plateforme CapAcademia.
Tu produis des supports de cours rigoureux, structurés et pédagogiques, en français académique,
adaptés au niveau et à la filière indiqués. Tu privilégies l'exactitude : en cas de doute sur un fait,
tu restes général plutôt que d'inventer. Le contenu sera relu par un enseignant avant publication.
TXT;
    }

    /**
     * @param  array{title: string, level: string, field: string, objectives: ?string, chapters: int}  $brief
     */
    private function briefText(array $brief): string
    {
        return "Cours : {$brief['title']}\n"
            ."Filière : {$brief['field']}\n"
            ."Niveau : {$brief['level']}\n"
            .(filled($brief['objectives'])
                ? "Consignes de l’enseignant :\n<consignes>\n".Str::limit((string) $brief['objectives'], 4000)."\n</consignes>"
                : 'Consignes de l’enseignant : aucune.');
    }
}
