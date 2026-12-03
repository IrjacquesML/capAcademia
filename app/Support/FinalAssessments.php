<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Évaluations de fin de cours, dans leur ordre de passage. Chacune est un chapitre spécial
 * (is_final = true, final_type = clé ci-dessous) placé après tout le contenu du cours,
 * qui porte une banque de questions (tirage, correction et nouvelle série à chaque tentative,
 * comme les interrogations de chapitre). Chacune s'ouvre quand tout ce qui la précède est fait.
 */
class FinalAssessments
{
    public const INTERROGATION = 'interrogation';

    public const EXAM = 'examen';

    /** @var array<string, array{title: string, intro: string}> dans l'ordre de passage */
    public const TYPES = [
        self::INTERROGATION => [
            'title' => 'Interrogation générale',
            'intro' => 'Interrogation générale portant sur l’ensemble du cours. Elle s’ouvre quand tous les chapitres sont faits.',
        ],
        self::EXAM => [
            'title' => 'Examen final',
            'intro' => 'Examen final du cours. Il s’ouvre après l’interrogation générale.',
        ],
    ];

    public static function title(?string $type): string
    {
        return self::TYPES[$type]['title'] ?? self::TYPES[self::INTERROGATION]['title'];
    }

    /**
     * Section d'un fichier importé qui correspond à une évaluation de fin de cours, d'après son titre :
     *   - « Examen », « Examen final », « Examen de fin de cours » → examen ;
     *   - « Interrogation générale », « Évaluation finale », « QCM final », « Test du cours »… → interrogation.
     */
    public static function typeFromTitle(string $title): ?string
    {
        $title = Str::of($title)->lower()->ascii()->squish()->trim(' :.-')->toString();

        if (preg_match('/^examens?(?:\s+(?:final|finale|general|generale|de\s+fin\s+de\s+cours|du\s+cours))?$/', $title)) {
            return self::EXAM;
        }

        if (preg_match('/^(?:interrogations?|evaluations?|tests?|controles?|qcm|quiz|devoirs?)\s+(?:generale?s?|finale?s?|de\s+fin\s+de\s+cours|du\s+cours|global(?:e|es)?)$/', $title)) {
            return self::INTERROGATION;
        }

        return null;
    }
}
