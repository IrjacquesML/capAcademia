<?php

namespace App\Services\CourseImport;

use Illuminate\Support\Str;

/**
 * Repères EXPLICITES de chapitres, communs à l'import Word et à l'import PDF.
 *
 * Un document qui écrit lui-même « Thème 1 », « Thème 2 »… (ou Chapitre, Leçon, Module, Séquence,
 * Unité, Séance) dit clairement où commencent ses chapitres : ce repère passe avant les styles
 * de titres Word, souvent appliqués de façon irrégulière (un sous-point en « Titre 1 », un thème
 * en simple gras…).
 */
class ChapterLabels
{
    /** « Thème 3 : L’entrepreneur », « CHAPITRE II - … », « Leçon 4. … » */
    public const NUMBERED = '/^(?<label>th[eè]mes?|chapitres?|chapters?|le[cç]ons?|lessons?|modules?|s[ée]quences?|unit[ée]s?|s[ée]ances?)\s+(?<num>\d{1,3}|[IVXLC]+)\b\s*[:.\-–—]?\s*(?<rest>.*)$/iu';

    /** Chapitres de fin, non numérotés : « Annexe : … », « Bibliographie », « Conclusion générale ». */
    public const CLOSING = '/^(?:annexes?|bibliographie|webographie|glossaire|conclusion\s+g[ée]n[ée]rale)\b/iu';

    /**
     * Libellé normalisé (« thème », « Thèmes », « THEME » → « theme ») et numéro, ou null.
     *
     * @return array{label: string, word: string, number: int, rest: string}|null
     */
    public static function match(string $text): ?array
    {
        if (! preg_match(self::NUMBERED, trim($text), $m)) {
            return null;
        }

        $number = ctype_digit($m['num']) ? (int) $m['num'] : self::romanToInt(strtoupper($m['num']));
        if ($number === null) {
            return null;
        }

        return [
            'label' => rtrim(Str::lower(Str::ascii($m['label'])), 's'),
            'word' => Str::ucfirst(Str::lower($m['label'])), // tel qu'écrit : « Thème », « Chapitre »
            'number' => $number,
            'rest' => trim($m['rest']),
        ];
    }

    /**
     * Garde la plus longue suite 1, 2, 3… d'un même libellé. Les mentions hors séquence
     * (« voir le thème 3 » en début de ligne, renvoi, doublon de sommaire) sont ignorées.
     *
     * @param  array<int, string>  $candidates  index → texte
     * @return list<int> index retenus, dans l'ordre ; vide si moins de 2
     */
    public static function sequence(array $candidates): array
    {
        $byLabel = [];
        foreach ($candidates as $index => $text) {
            $match = self::match($text);
            if ($match === null) {
                continue;
            }

            $label = $match['label'];
            $expected = isset($byLabel[$label]) ? $byLabel[$label]['next'] : 1;
            if ($match['number'] !== $expected) {
                continue;
            }

            $byLabel[$label]['indexes'][] = $index;
            $byLabel[$label]['next'] = $expected + 1;
        }

        $best = [];
        foreach ($byLabel as $entry) {
            if (count($entry['indexes']) > count($best)) {
                $best = $entry['indexes'];
            }
        }

        return count($best) >= 2 ? $best : [];
    }

    /** Titre numéroté à deux niveaux : « I.1. Les réseaux », « III.2.Les masques » (numéro collé accepté), « 2.3 Titre ». */
    public const TWO_LEVEL = '/^(?<a>[IVXLC]+|\d{1,3})\.(?<b>\d{1,3})\.?\s*(?<rest>[^\d\s.].*)$/u';

    /**
     * Plus longue suite stricte de titres numérotés à deux niveaux : I.1, I.2, II.1, II.2, III.1…
     * (le premier vaut x.1 ; ensuite même numéro de partie +1, ou partie suivante et .1).
     * Une ligne hors séquence (valeur « 1.5 Mbit/s », renvoi, liste « 2.1 ») est ignorée.
     *
     * @param  array<int, string>  $candidates  index → texte
     * @return array<int, array{major: int, number: string}> index retenus → numéro ; vide si moins de 2
     */
    public static function twoLevelSequence(array $candidates): array
    {
        $found = [];
        $previous = null;
        $roman = null;

        foreach ($candidates as $index => $text) {
            if (! preg_match(self::TWO_LEVEL, trim($text), $m)) {
                continue;
            }
            $isRoman = ! ctype_digit($m['a']);
            $a = $isRoman ? self::romanToInt($m['a']) : (int) $m['a'];
            $b = (int) $m['b'];
            if ($a === null || ($roman !== null && $roman !== $isRoman)) {
                continue;
            }
            $expected = $previous === null
                ? $b === 1
                : ($a === $previous[0] && $b === $previous[1] + 1) || ($a === $previous[0] + 1 && $b === 1);
            if (! $expected) {
                continue;
            }
            $roman ??= $isRoman;
            $previous = [$a, $b];
            $found[$index] = ['major' => $a, 'number' => $m['a'].'.'.$m['b']];
        }

        return count($found) >= 2 ? $found : [];
    }

    /**
     * Titre de partie : « Première partie Le concept… », « Troisième partie », « Partie 2 : … ».
     *
     * @return array{number: int, title: string}|null
     */
    public static function part(string $text): ?array
    {
        $text = Str::squish($text);
        if (preg_match('/^(?<ord>[\p{L}\d]+)\s+partie\b\s*[:.\-–]?\s*(?<title>.*)$/iu', $text, $m)) {
            $number = self::ordinal($m['ord']);
        } elseif (preg_match('/^partie\s+(?<n>\d{1,2}|[IVXLC]+)\b\s*[:.\-–]?\s*(?<title>.*)$/iu', $text, $m)) {
            $number = ctype_digit($m['n']) ? (int) $m['n'] : self::romanToInt(strtoupper($m['n']));
        } else {
            return null;
        }

        return $number === null ? null : ['number' => $number, 'title' => trim($m['title'])];
    }

    public static function toRoman(int $number): string
    {
        $result = '';
        foreach (['C' => 100, 'XC' => 90, 'L' => 50, 'XL' => 40, 'X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1] as $roman => $value) {
            while ($number >= $value) {
                $result .= $roman;
                $number -= $value;
            }
        }

        return $result;
    }

    private static function ordinal(string $word): ?int
    {
        $word = Str::lower(Str::ascii($word));
        $words = [
            'premiere' => 1, 'premier' => 1, 'deuxieme' => 2, 'seconde' => 2, 'second' => 2, 'troisieme' => 3,
            'quatrieme' => 4, 'cinquieme' => 5, 'sixieme' => 6, 'septieme' => 7, 'huitieme' => 8,
            'neuvieme' => 9, 'dixieme' => 10, 'onzieme' => 11, 'douzieme' => 12,
        ];

        return $words[$word] ?? (preg_match('/^(\d{1,2})(?:re|er|e|eme)$/', $word, $m) ? (int) $m[1] : null);
    }

    /**
     * Titre de chapitre suivi, dans le même paragraphe, de son premier sous-titre :
     * « Thème 7 : L’estimation … technique 1. L’estimation du chiffre d’affaire (CA) ».
     *
     * @return array{0: string, 1: ?string} [titre, sous-titre détaché]
     */
    public static function splitTrailingSubheading(string $title): array
    {
        if (preg_match('/^(?<title>.*?\S)\s+(?<sub>\d{1,2}\s*[.)\-]\s*\p{Lu}.{2,})$/u', $title, $m)
            && self::match($m['title']) !== null) {
            return [$m['title'], $m['sub']];
        }

        return [$title, null];
    }

    /**
     * Filigrane ou texte codé : un seul « mot » d'au moins 10 lettres avec une suite de 6 consonnes
     * ou plus (« ZZZIVMHVDJDGLULQIR »), ce qu'aucun mot français ne contient.
     */
    public static function isNoise(string $text): bool
    {
        $text = trim($text);

        return $text !== ''
            && ! preg_match('/\s/u', $text)
            && mb_strlen($text) >= 10
            && (bool) preg_match('/[bcdfghjklmnpqrstvwxz]{6,}/i', $text);
    }

    private static function romanToInt(string $roman): ?int
    {
        $values = ['I' => 1, 'V' => 5, 'X' => 10, 'L' => 50, 'C' => 100];
        $total = 0;
        $chars = str_split($roman);

        foreach ($chars as $i => $char) {
            $value = $values[$char] ?? null;
            if ($value === null) {
                return null;
            }
            $next = $values[$chars[$i + 1] ?? ''] ?? 0;
            $total += $value < $next ? -$value : $value;
        }

        return $total > 0 ? $total : null;
    }
}
