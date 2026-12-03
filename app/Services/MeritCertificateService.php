<?php

namespace App\Services;

use App\Models\CertificateAppreciation;
use App\Models\Course;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Ai\AiGenerationException;
use App\Services\Ai\AiGenerator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Brevet de mérite : moyenne des meilleures notes par interrogation, mention calculée
 * de façon déterministe, appréciation personnalisée rédigée une fois par l'IA puis figée.
 */
class MeritCertificateService
{
    public function __construct(private readonly AiGenerator $ai) {}

    /**
     * @return array{average: float, mention: string, appreciation: string, issued_at: Carbon, details: list<array{chapter: string, best: float, attempts: int}>}
     */
    public function forStudent(User $user, Course $course): array
    {
        $details = $this->details($user, $course);
        $average = $details === [] ? 0.0 : round(array_sum(array_column($details, 'best')) / count($details), 2);
        $mention = $this->mention($average);

        $stored = CertificateAppreciation::query()
            ->where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->first();

        if ($stored !== null) {
            return [
                'average' => (float) $stored->average,
                'mention' => $stored->mention,
                'appreciation' => $stored->appreciation,
                'issued_at' => $stored->issued_at,
                'details' => $details,
            ];
        }

        $appreciation = $this->writeAppreciation($user, $course, $average, $mention, $details);

        if ($appreciation === null) {
            // IA indisponible : appréciation standard, non figée (une version personnalisée sera rédigée plus tard).
            return [
                'average' => $average,
                'mention' => $mention,
                'appreciation' => $this->fallbackAppreciation($user, $course, $mention),
                'issued_at' => now(),
                'details' => $details,
            ];
        }

        $stored = CertificateAppreciation::query()->firstOrCreate(
            ['user_id' => $user->id, 'course_id' => $course->id],
            [
                'average' => $average,
                'mention' => $mention,
                'appreciation' => $appreciation,
                'issued_at' => now(),
            ],
        );

        return [
            'average' => (float) $stored->average,
            'mention' => $stored->mention,
            'appreciation' => $stored->appreciation,
            'issued_at' => $stored->issued_at,
            'details' => $details,
        ];
    }

    public function mention(float $average): string
    {
        return match (true) {
            $average >= 90 => 'Excellence',
            $average >= 80 => 'Très bien',
            $average >= 70 => 'Bien',
            $average >= 60 => 'Assez bien',
            default => 'Passable',
        };
    }

    /**
     * @return list<array{chapter: string, best: float, attempts: int}>
     */
    private function details(User $user, Course $course): array
    {
        $course->loadMissing(['chapters' => fn ($q) => $q->published()->with('quiz')]);

        $details = [];
        foreach ($course->chapters as $chapter) {
            if ($chapter->quiz === null) {
                continue;
            }

            $attempts = QuizAttempt::query()
                ->where('user_id', $user->id)
                ->where('quiz_id', $chapter->quiz->id);

            $details[] = [
                'chapter' => $chapter->title,
                'best' => (float) ((clone $attempts)->max('percentage') ?? 0),
                'attempts' => (clone $attempts)->count(),
            ];
        }

        return $details;
    }

    /**
     * @param  list<array{chapter: string, best: float, attempts: int}>  $details
     */
    private function writeAppreciation(User $user, Course $course, float $average, string $mention, array $details): ?string
    {
        if (! $this->ai->isConfigured()) {
            return null;
        }

        $results = collect($details)
            ->map(fn (array $d): string => "- {$d['chapter']} : meilleure note {$d['best']} % en {$d['attempts']} tentative(s)")
            ->implode("\n");

        $firstName = Str::of($user->name)->trim()->before(' ')->toString() ?: $user->name;

        try {
            $data = $this->ai->json(
                'Tu es le responsable pédagogique de la plateforme CapAcademia. Tu rédiges les appréciations officielles des brevets de mérite : '
                .'ton solennel, chaleureux et sincère, en français soutenu, sans exagération ni flatterie creuse, sans emoji, sans inventer de faits.',
                "Rédige l’appréciation du brevet de mérite (2 à 3 phrases, 70 mots maximum, à la troisième personne) pour :\n"
                ."Étudiant(e) : {$user->name} (prénom usuel : {$firstName})\n"
                ."Formation : {$course->title}\n"
                ."Moyenne des meilleures notes : {$average} % — mention « {$mention} »\n"
                ."Résultats par chapitre :\n{$results}\n\n"
                .'Souligne les points forts réels (chapitres les mieux réussis, persévérance si plusieurs tentatives) et termine par un encouragement pour la suite du parcours. '
                .'N’utilise ni le genre grammatical présumé de l’étudiant(e) ni de formule genrée : emploie son nom ou des tournures neutres.',
                [
                    'type' => 'object',
                    'properties' => ['appreciation' => ['type' => 'string']],
                    'required' => ['appreciation'],
                    'additionalProperties' => false,
                ],
                2000,
                'low',
            );
        } catch (AiGenerationException $e) {
            Log::warning('Appréciation IA du brevet indisponible.', ['message' => $e->getMessage()]);

            return null;
        }

        $text = Str::limit(trim(strip_tags((string) ($data['appreciation'] ?? ''))), 800, '…');

        return $text !== '' ? $text : null;
    }

    private function fallbackAppreciation(User $user, Course $course, string $mention): string
    {
        return "{$user->name} a suivi avec assiduité la formation « {$course->title} » et validé l’ensemble de ses interrogations, "
            ."obtenant la mention « {$mention} ». Ce brevet salue son engagement et l’encourage à poursuivre son parcours avec la même rigueur.";
    }
}
