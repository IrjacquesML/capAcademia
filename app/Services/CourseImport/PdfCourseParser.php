<?php

namespace App\Services\CourseImport;

use App\Services\WordImport\ParsedChapter;
use App\Services\WordImport\ParsedCourseDocument;
use App\Services\WordImport\ParsedSection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Reconstruit un cours (chapitres + contenu) à partir du TEXTE d'un PDF.
 *
 * Un PDF ne décrit que des lignes placées sur des pages : il n'y a ni « titre », ni « paragraphe ».
 * On retrouve donc la structure par des indices robustes, dans cet ordre de préférence :
 *   1. titres numérotés à deux niveaux « I.1. », « II.3. », « 2.4 » (cas des supports de cours) ;
 *   2. lignes « Chapitre 1 », « Chapitre 2 »… ;
 *   3. titres à un niveau « I. », « II. »… ;
 *   4. à défaut, un chapitre toutes les PAGES_PER_CHUNK pages (l'administrateur renomme ensuite).
 * Pour éviter les faux titres (« 1.5 Mbit/s… » en début de ligne), une numérotation n'est retenue
 * que si elle se suit exactement : I.1, I.2, II.1… — toute ligne hors séquence reste du texte.
 *
 * Nettoyage : pages de sommaire, numéros de page, en-têtes / pieds de page répétés et pictogrammes
 * isolés (« ? », « ! ») sont retirés. Images et tableaux ne sont pas repris : le rapport le signale.
 * Aucune question n'est déduite d'un PDF (il ne dit pas quelle proposition est correcte).
 */
class PdfCourseParser
{
    public const MAX_PAGES = 1500;

    private const PAGES_PER_CHUNK = 10;

    private const MAX_TITLE_LENGTH = 150;

    /** Marque de puce en début de ligne. */
    private const BULLET = '[•◦▪●\-–—]';

    /** Intertitres non numérotés reconnus seuls sur leur ligne. */
    private const KEYWORD_HEADING = '/^(?:introduction|conclusion|résumé|en résumé|à retenir)$/iu';

    /** @var list<string> */
    private array $notes = [];

    /** Chapitres à intitulés explicites : les lignes « 1. … », « 2.1. … » courtes sont des intertitres. */
    private bool $genericSubheadings = false;

    /** @var list<string> En-têtes de page retirés : ils donnent parfois le titre des parties. */
    private array $runningHeaders = [];

    /**
     * @return array{document: ParsedCourseDocument, notes: list<string>}
     */
    public function parse(string $path, string $fallbackTitle): array
    {
        $this->notes = [];
        $this->runningHeaders = [];

        $pages = $this->cleanPages($this->extractPages($path));
        $lines = $this->mergeWrappedHeadings(array_merge(...array_map(fn (array $page): array => $page['lines'], $pages ?: [['lines' => []]])));

        if (mb_strlen(implode('', $lines)) < 20) {
            throw new InvalidArgumentException('Ce PDF ne contient pas de texte exploitable (document scanné ou composé d’images ?). Utilisez un PDF « texte » ou le fichier Word d’origine.');
        }

        $structure = $this->structureFromHeadings($lines)
            ?? ['chapters' => $this->chaptersFromPages($pages), 'sections' => [], 'preface' => []];

        // Avant-propos : un vrai texte devient un chapitre « Introduction » (hors partie) ;
        // quelques lignes seulement (page de titre, auteur) vont dans la description du cours.
        $chapters = $structure['chapters'];
        $description = null;
        $preface = $this->toHtml($structure['preface'], null);
        $title = $this->humanize($fallbackTitle);
        if (count($structure['preface']) <= 2 && mb_strlen(implode(' ', $structure['preface'])) <= 120 && $structure['preface'] !== []) {
            // Une ou deux lignes courtes avant le premier chapitre : c'est le titre du document.
            $title = Str::limit(implode(' ', $structure['preface']), 255, '');
        } elseif (mb_strlen(strip_tags($preface)) >= 300) {
            array_unshift($chapters, new ParsedChapter('Introduction', $preface));
        } elseif ($preface !== '') {
            $description = $preface;
        }

        $this->notes[] = 'PDF : les images, tableaux et la mise en forme ne sont pas repris. Relisez chaque chapitre.';
        $this->notes[] = 'PDF : aucune question n’est créée automatiquement. Ajoutez la banque de questions depuis chaque chapitre.';

        return [
            'document' => new ParsedCourseDocument(
                $title,
                $description,
                array_slice($chapters, 0, StructuredCourseParser::MAX_CHAPTERS),
                sections: $structure['sections'],
            ),
            'notes' => $this->notes,
        ];
    }

    // ---------------------------------------------------------------- Lecture du PDF

    /**
     * @return list<string> texte brut de chaque page
     */
    private function extractPages(string $path): array
    {
        try {
            $config = new Config;
            $config->setRetainImageContent(false); // on ne garde que le texte : moins de mémoire
            $document = (new Parser([], $config))->parseFile($path);
            $pages = $document->getPages();
        } catch (Throwable $e) {
            throw new InvalidArgumentException(str_contains(strtolower($e->getMessage()), 'secured')
                ? 'Ce PDF est protégé (mot de passe ou chiffrement) : enregistrez-en une copie non protégée.'
                : 'Ce PDF est illisible ou endommagé.');
        }

        if (count($pages) > self::MAX_PAGES) {
            throw new InvalidArgumentException('Le PDF dépasse '.self::MAX_PAGES.' pages : découpez-le en plusieurs imports.');
        }

        $texts = [];
        $unreadable = 0;
        foreach ($pages as $page) {
            try {
                $texts[] = $page->getText();
            } catch (Throwable) {
                $texts[] = '';
                $unreadable++;
            }
        }

        if ($unreadable > 0) {
            $this->notes[] = "PDF : {$unreadable} page(s) illisible(s) ignorée(s).";
        }

        return $texts;
    }

    /**
     * Découpe en lignes et retire ce qui n'est pas du contenu.
     *
     * @param  list<string>  $texts
     * @return list<array{number: int, lines: list<string>}>
     */
    private function cleanPages(array $texts): array
    {
        $pages = [];
        $tocPages = 0;

        foreach ($texts as $index => $text) {
            // Espaces insécables (fréquents avant « : ? ! » en français) → espaces normaux.
            $text = str_replace(["\u{202F}", "\u{00A0}", "\t"], ' ', $text);
            // Certains PDF (exportés depuis Word) livrent les caractères Windows-1252 0x80–0x9F tels quels :
            // U+0092 au lieu de « ’ », U+0096 au lieu de « – »… On les remet dans le bon jeu de caractères.
            $text = (string) preg_replace_callback(
                '/[\x{80}-\x{9F}]/u',
                fn (array $m): string => mb_convert_encoding(chr(mb_ord($m[0])), 'UTF-8', 'Windows-1252'),
                $text,
            );
            $lines = [];
            foreach (preg_split('/\R/u', $text) ?: [] as $line) {
                // Puces dessinées avec une police de symboles : caractères de contrôle (\x01, \x02…) ou
                // symboles Wingdings (zone privée U+F0xx) en début de ligne → « • ».
                $line = (string) preg_replace('/^[\x{01}-\x{08}\x{F000}-\x{F0FF}\x{25AA}\x{25CF}\x{2022}]+\s*/u', '• ', $line);
                $line = Str::squish((string) preg_replace('/[\x{00}-\x{08}\x{0B}\x{0E}-\x{1F}\x{F000}-\x{F0FF}]/u', '', $line));
                // Numéros de page (« 12 », « Page 3 / 40 ») et pictogrammes isolés (« ? », « ! », « i »).
                if ($line === '' || mb_strlen($line) <= 1 || ChapterLabels::isNoise($line)
                    || preg_match('/^(?:page\s*)?\d{1,4}(?:\s*(?:\/|sur)\s*\d{1,4})?$/iu', $line)) {
                    continue;
                }
                $lines[] = $line;
            }

            if ($this->isTableOfContents($lines)) {
                $tocPages++;

                continue;
            }

            $pages[] = ['number' => $index + 1, 'lines' => $lines];
        }

        if ($tocPages > 0) {
            $this->notes[] = "PDF : {$tocPages} page(s) de sommaire ignorée(s).";
        }

        return $this->stripRunningHeaders($pages);
    }

    /**
     * Sommaire : beaucoup de lignes à points de suite (« Titre . . . . . 12 »).
     *
     * @param  list<string>  $lines
     */
    private function isTableOfContents(array $lines): bool
    {
        // Points de suite qui mènent à un numéro de page (ou en fin de ligne, l'entrée continuant dessous).
        // Une sortie de commande (« Suffixe DNS . . . . : home ») a des points de suite suivis d'une valeur : pas un sommaire.
        $leaders = count(array_filter($lines, fn (string $l): bool => (bool) preg_match('/(?:\.\s?){4,}\s*\d{0,4}\s*$/u', $l)));
        if ($leaders >= 3 && $leaders >= count($lines) * 0.3) {
            return true;
        }

        // Sommaire sans points de suite : « Thème 1 : L’entreprise 3 », une entrée par ligne, numéro de page au bout.
        $entries = count(array_filter($lines, fn (string $l): bool => mb_strlen($l) >= 8 && mb_strlen($l) <= 160
            && (bool) preg_match('/\p{L}.*\s\d{1,4}$/u', $l)
            // Index ou liste d'abréviations (« … Protocol. 256 », « 256, 257 », « 64– 66 ») : du contenu, pas un sommaire.
            && ! preg_match('/(?:[.,;]|[–-])\s*\d{1,4}$/u', $l)));
        $titled = $lines !== [] && preg_match('/^(?:table\s+des\s+mati[eè]res|sommaire|contents|table\s+of\s+contents)\b/iu', $lines[0]);

        return ($entries >= 4 && $entries >= count($lines) * 0.6)
            || ($titled && $entries >= 3 && $entries >= count($lines) * 0.3);
    }

    /**
     * En-têtes et pieds de page : première / dernière ligne identique sur au moins 3 pages.
     *
     * @param  list<array{number: int, lines: list<string>}>  $pages
     * @return list<array{number: int, lines: list<string>}>
     */
    private function stripRunningHeaders(array $pages): array
    {
        $count = fn (int $position): array => array_count_values(array_filter(array_map(
            fn (array $page): ?string => $page['lines'] === [] ? null : ($position === 0 ? $page['lines'][0] : $page['lines'][array_key_last($page['lines'])]),
            $pages,
        ), 'is_string'));

        // « Introduction » / « Conclusion » ouvrent souvent plusieurs pages : ce sont des intertitres, pas des en-têtes.
        $repeated = fn (array $counts): array => array_filter(
            $counts,
            fn (int $n, string|int $line): bool => $n >= 3 && ! preg_match(self::KEYWORD_HEADING, (string) $line),
            ARRAY_FILTER_USE_BOTH,
        );
        $headers = $repeated($count(0));
        $footers = $repeated($count(-1));
        $this->runningHeaders = array_map('strval', array_keys($headers + $footers));

        foreach ($pages as &$page) {
            if ($page['lines'] !== [] && isset($headers[$page['lines'][0]])) {
                array_shift($page['lines']);
            }
            if ($page['lines'] !== [] && isset($footers[$page['lines'][array_key_last($page['lines'])]])) {
                array_pop($page['lines']);
            }
        }

        return $pages;
    }

    /**
     * Un titre trop long pour la largeur de page continue sur la ligne suivante :
     * « III.2. Les masques de sous-réseaux : à la » + « découverte du subnetting ».
     * La suite d'un titre commence par une minuscule, contrairement au paragraphe qui le suit.
     * (Sur une ligne de texte ordinaire, ce recollage est sans effet : les lignes d'un paragraphe
     * sont de toute façon réunies.)
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function mergeWrappedHeadings(array $lines): array
    {
        $merged = [];
        $count = count($lines);

        for ($i = 0; $i < $count; $i++) {
            $line = $lines[$i];

            if (preg_match('/^(?:(?:[IVXLC]+|\d{1,3})(?:\.\d{1,3})*\.?|(?:th[eè]me|chapitre|le[cç]on|module|s[ée]quence|unit[ée]|s[ée]ance)s?\s+\S+|partie\s+\S+|[\p{L}\d]+\s+partie)\s+\S/iu', $line)) {
                // Au plus deux lignes de suite, et seulement si le tout reste de la taille d'un titre.
                for ($n = 0; $n < 2 && $i + 1 < $count; $n++) {
                    $next = $lines[$i + 1];
                    if (! preg_match('/^\p{Ll}/u', $next) || mb_strlen($line.' '.$next) > self::MAX_TITLE_LENGTH) {
                        break;
                    }
                    $line .= ' '.$next;
                    $i++;
                }
            }

            // « Troisième partie » seul sur sa ligne : le titre est la ligne suivante, quelle que soit sa casse.
            if ($i + 1 < $count && preg_match('/^(?:[\p{L}\d]+\s+partie|partie\s+\S+)$/iu', $line)
                && mb_strlen($lines[$i + 1]) <= 100 && ! preg_match('/^(?:[IVXLC]+\.|\d)/u', $lines[$i + 1])
                && ! preg_match(self::KEYWORD_HEADING, $lines[$i + 1])) {
                $line .= ' '.$lines[++$i];
            }

            $merged[] = $line;
        }

        return $merged;
    }

    // ---------------------------------------------------------------- Découpage : parties et chapitres

    /**
     * Repère parties et chapitres, puis range chaque ligne au bon endroit :
     *   - avant la première partie / le premier chapitre : avant-propos du cours ;
     *   - entre un titre de partie et son premier chapitre : introduction de la partie ;
     *   - dans un chapitre : son contenu (intertitres I.1.1, I.1.1.1… conservés à leur niveau) ;
     *   - « Conclusion » finale d'une partie (après la conclusion de son dernier chapitre) : conclusion de la partie.
     *
     * @param  list<string>  $lines
     * @return array{chapters: list<ParsedChapter>, sections: list<ParsedSection>, preface: list<string>}|null
     *                                                                                                         null si aucun système de titres fiable n'est trouvé
     */
    private function structureFromHeadings(array $lines): ?array
    {
        // 1. Intitulés explicites (« Thème 1 », « Chapitre 2 »…) : le document dit lui-même où sont ses
        //    chapitres. Prioritaires : sinon « 2.1 », « 3.1 » (sous-points d'un thème) seraient pris pour des chapitres.
        $twoLevels = false;
        $this->genericSubheadings = false;
        $chapters = $this->explicitChapters($lines);
        if ($chapters !== null) {
            $word = (string) ChapterLabels::match((string) reset($chapters)['line'])['word'];
            $label = "intitulés « {$word} 1 », « {$word} 2 »…";
            $this->genericSubheadings = true;
        } else {
            $twoLevels = true;
            $chapters = $this->sequence($lines, '/^(?<a>[IVXLC]+|\d{1,3})\.(?<b>\d{1,3})\.?\s+(?<title>\S.*)$/u', twoLevels: true);
            $label = 'titres numérotés (I.1., I.2.…)';
        }

        if ($chapters === null) {
            $twoLevels = false;
            $chapters = $this->sequence($lines, '/^chapitre\s+(?<a>[IVXLC]+|\d{1,3})\b\s*[:.\-–]?\s*(?<title>.*)$/iu', twoLevels: false);
            $label = 'lignes « Chapitre N »';
        }

        if ($chapters === null) {
            $chapters = $this->sequence($lines, '/^(?<a>[IVXLC]+|\d{1,3})\.\s+(?<title>\D.*)$/u', twoLevels: false);
            $label = 'titres numérotés (I., II.…)';
        }

        if ($chapters === null) {
            return null;
        }

        $parts = $this->parts($lines, $chapters, $twoLevels);

        /** @var array<int, array{kind: string, title: string, number: string}> $marks index de ligne → titre */
        $marks = [];
        foreach ($parts as $i => $part) {
            $marks[$i] = ['kind' => 'part', 'title' => $part['title'], 'number' => ''];
        }
        foreach ($chapters as $i => $chapter) {
            $marks[$i] = ['kind' => 'chapter', 'title' => $chapter['line'], 'number' => $chapter['number'], 'major' => $chapter['major'], 'sub' => $chapter['sub'] ?? null];
        }
        ksort($marks);

        $preface = [];
        $sections = [];   // list<array{title: string, intro: list<string>}>
        $raw = [];        // list<array{title: string, number: string, major: int, lines: list<string>, section: ?int}>
        $current = null;  // indice dans $raw du chapitre en cours

        foreach ($lines as $i => $line) {
            $mark = $marks[$i] ?? null;

            if ($mark !== null && $mark['kind'] === 'part') {
                $sections[] = ['title' => $mark['title'], 'intro' => []];
                $current = null;
            } elseif ($mark !== null) {
                $raw[] = [
                    'title' => Str::limit($mark['title'], 255, ''),
                    'number' => $mark['number'],
                    'major' => $mark['major'],
                    // Sous-titre collé au titre (« … technique 1. L’estimation… ») : il ouvre le chapitre.
                    'lines' => $mark['sub'] !== null ? [$mark['sub']] : [],
                    'section' => $sections === [] ? null : array_key_last($sections),
                ];
                $current = array_key_last($raw);
            } elseif ($current !== null) {
                $raw[$current]['lines'][] = $line;
            } elseif ($sections !== []) {
                $sections[array_key_last($sections)]['intro'][] = $line;
            } else {
                $preface[] = $line;
            }
        }

        // Aucun titre de partie dans le corps, mais une numérotation I.1 / II.1 : une partie par numéro
        // majeur, titrée d'après l'en-tête de page (« II. Un modèle qui en tient une couche ») s'il existe.
        if ($sections === [] && $twoLevels && count(array_unique(array_column($raw, 'major'))) > 1) {
            $byMajor = [];
            foreach ($raw as &$chapter) {
                if (! isset($byMajor[$chapter['major']])) {
                    $byMajor[$chapter['major']] = count($sections);
                    $sections[] = ['title' => $this->partTitleFromHeaders($chapter['number']), 'intro' => []];
                }
                $chapter['section'] = $byMajor[$chapter['major']];
            }
            unset($chapter);
        }

        // Conclusion de partie : le dernier chapitre d'une partie contient sa propre « Conclusion »,
        // puis celle de la partie. S'il y en a au moins deux, la dernière revient à la partie.
        $conclusions = [];
        foreach ($sections as $s => $section) {
            $last = null;
            foreach ($raw as $c => $chapter) {
                if ($chapter['section'] === $s) {
                    $last = $c;
                }
            }
            if ($last === null) {
                continue;
            }
            $positions = array_keys(array_filter($raw[$last]['lines'], fn (string $l): bool => (bool) preg_match('/^conclusion$/iu', $l)));
            if (count($positions) >= 2) {
                $cut = end($positions);
                $conclusions[$s] = array_slice($raw[$last]['lines'], $cut);
                $raw[$last]['lines'] = array_slice($raw[$last]['lines'], 0, $cut);
            }
        }

        $parsedSections = [];
        foreach ($sections as $s => $section) {
            $parsedSections[] = new ParsedSection(
                $section['title'],
                $this->toHtml($section['intro'], null),
                $this->toHtml($conclusions[$s] ?? [], null),
            );
        }

        $parsedChapters = array_map(
            fn (array $c): ParsedChapter => new ParsedChapter($c['title'], $this->toHtml($c['lines'], $c['number']), section: $c['section']),
            array_slice($raw, 0, StructuredCourseParser::MAX_CHAPTERS),
        );

        $this->notes[] = 'PDF : '.($parsedSections !== [] ? count($parsedSections).' partie(s) et ' : '')
            .count($parsedChapters).' chapitre(s) détecté(s) d’après les '.$label.'.';

        return ['chapters' => $parsedChapters, 'sections' => $parsedSections, 'preface' => $preface];
    }

    /**
     * Chapitres annoncés par un intitulé numéroté qui se suit (« Thème 1 », « Thème 2 »…),
     * plus les chapitres de fin non numérotés (« Annexe : … », « Bibliographie ») qui suivent le dernier.
     *
     * @param  list<string>  $lines
     * @return array<int, array{number: string, major: int, line: string, sub: ?string}>|null
     */
    private function explicitChapters(array $lines): ?array
    {
        $candidates = array_filter($lines, fn (string $l): bool => mb_strlen($l) <= 200);
        $indexes = ChapterLabels::sequence($candidates);
        if ($indexes === []) {
            return null;
        }

        $found = [];
        foreach ($indexes as $index) {
            [$title, $sub] = ChapterLabels::splitTrailingSubheading($lines[$index]);
            $number = ChapterLabels::match($lines[$index])['number'];
            $found[$index] = ['number' => (string) $number, 'major' => $number, 'line' => $title, 'sub' => $sub];
        }

        $last = end($indexes);
        foreach ($lines as $index => $line) {
            if ($index > $last && mb_strlen($line) <= 120 && preg_match(ChapterLabels::CLOSING, $line)) {
                $found[$index] = ['number' => '', 'major' => 0, 'line' => $line, 'sub' => null];
            }
        }
        ksort($found);

        return $found;
    }

    /**
     * Repère une numérotation qui se suit exactement (1, 2, 3… ou I.1, I.2, II.1…).
     * Les sommaires ayant été retirés, chaque numéro n'apparaît normalement qu'une fois ;
     * une ligne hors séquence (renvoi, liste, valeur numérique) est ignorée.
     *
     * @return array<int, array{number: string, major: int, line: string}>|null index de ligne → titre ; null si moins de 2 titres
     */
    private function sequence(array $lines, string $pattern, bool $twoLevels): ?array
    {
        $found = [];
        $previous = null; // [a, b]
        $roman = null;    // le premier titre fixe le système de numérotation (romain ou arabe)

        foreach ($lines as $i => $line) {
            if (mb_strlen($line) > self::MAX_TITLE_LENGTH || ! preg_match($pattern, $line, $m)) {
                continue;
            }

            $isRoman = ! ctype_digit($m['a']);
            $a = $isRoman ? $this->romanToInt($m['a']) : (int) $m['a'];
            $b = $twoLevels ? (int) $m['b'] : 0;

            if ($a === null || ($roman !== null && $roman !== $isRoman)) {
                continue;
            }

            $expected = $previous === null
                ? ($twoLevels ? $b === 1 : $a === 1)
                : ($twoLevels
                    ? ($a === $previous[0] && $b === $previous[1] + 1) || ($a === $previous[0] + 1 && $b === 1)
                    : $a === $previous[0] + 1);

            if (! $expected) {
                continue;
            }

            $roman ??= $isRoman;
            $previous = [$a, $b];
            $found[$i] = ['number' => $twoLevels ? $m['a'].'.'.$m['b'] : $m['a'], 'major' => $a, 'line' => $line];
        }

        return count($found) >= 2 ? $found : null;
    }

    /**
     * Titres de partie, numérotés 1, 2, 3… sans saut :
     *   - « Première partie Le concept et les bases », « 2e partie : … », « Partie 3 – … » ;
     *   - « I. Le concept et les bases » quand les chapitres sont numérotés I.1, I.2… — retenu seulement
     *     si le chapitre qui suit est bien « I.1 » (une liste « 1. … 2. … » du texte n'est jamais une partie).
     *
     * @param  array<int, array{number: string, major: int, line: string}>  $chapters
     * @return array<int, array{title: string}> index de ligne → partie
     */
    private function parts(array $lines, array $chapters, bool $twoLevels): array
    {
        $found = [];
        $expected = 1;
        $roman = $twoLevels && ! ctype_digit(explode('.', (string) (reset($chapters)['number'] ?? '1'))[0]);

        foreach ($lines as $i => $line) {
            if (mb_strlen($line) > self::MAX_TITLE_LENGTH) {
                continue;
            }

            $number = null;
            $title = '';
            $confirm = false;

            if (preg_match('/^(?<ord>[\p{L}\d]+)\s+partie\b\s*[:.\-–]?\s*(?<title>.*)$/iu', $line, $m)) {
                $number = $this->ordinal($m['ord']);
                $title = $m['title'];
            } elseif (preg_match('/^partie\s+(?<a>\d{1,2}|[IVXLC]+)\b\s*[:.\-–]?\s*(?<title>.*)$/iu', $line, $m)) {
                $number = ctype_digit($m['a']) ? (int) $m['a'] : $this->romanToInt(strtoupper($m['a']));
                $title = $m['title'];
            } elseif ($twoLevels && preg_match('/^(?<a>[IVXLC]+|\d{1,3})\.\s+(?<title>\D.*)$/u', $line, $m)) {
                $number = ctype_digit($m['a']) ? (int) $m['a'] : $this->romanToInt($m['a']);
                $title = $m['title'];
                $confirm = true;
            }

            if ($number !== $expected) {
                continue;
            }

            if ($confirm) {
                $next = null;
                foreach ($chapters as $chapterIndex => $chapter) {
                    if ($chapterIndex > $i) {
                        $next = $chapter;
                        break;
                    }
                }
                if ($next === null || $next['major'] !== $number || ! str_ends_with($next['number'], '.1')) {
                    continue;
                }
            }

            $title = Str::squish($title);
            $prefix = $twoLevels ? ($roman ? $this->intToRoman($number) : (string) $number).'. ' : 'Partie '.$number.' : ';
            $found[$i] = ['title' => $title === '' ? 'Partie '.$number : $prefix.Str::ucfirst($title)];
            $expected++;
        }

        return $found;
    }

    /**
     * Titre d'une partie d'après l'en-tête de page retiré (« II. Un modèle qui en tient une couche »).
     */
    private function partTitleFromHeaders(string $chapterNumber): string
    {
        $major = explode('.', $chapterNumber)[0];

        foreach ($this->runningHeaders as $header) {
            if (preg_match('/^'.preg_quote($major, '/').'\.\s+(\D.*)$/u', $header, $m)) {
                return $major.'. '.$m[1];
            }
        }

        return 'Partie '.$major;
    }

    private function ordinal(string $word): ?int
    {
        $word = Str::lower(Str::ascii($word));
        $words = [
            'premiere' => 1, 'premier' => 1, 'deuxieme' => 2, 'seconde' => 2, 'second' => 2, 'troisieme' => 3,
            'quatrieme' => 4, 'cinquieme' => 5, 'sixieme' => 6, 'septieme' => 7, 'huitieme' => 8,
            'neuvieme' => 9, 'dixieme' => 10, 'onzieme' => 11, 'douzieme' => 12,
        ];

        if (isset($words[$word])) {
            return $words[$word];
        }

        // « 1re », « 2e », « 3ème », « 4eme »
        return preg_match('/^(\d{1,2})(?:re|er|e|eme)$/', $word, $m) ? (int) $m[1] : null;
    }

    /**
     * Repli : un chapitre toutes les PAGES_PER_CHUNK pages.
     *
     * @param  list<array{number: int, lines: list<string>}>  $pages
     * @return list<ParsedChapter>
     */
    private function chaptersFromPages(array $pages): array
    {
        $pages = array_values(array_filter($pages, fn (array $p): bool => $p['lines'] !== []));
        $size = max(self::PAGES_PER_CHUNK, (int) ceil(count($pages) / StructuredCourseParser::MAX_CHAPTERS));

        $chapters = [];
        foreach (array_chunk($pages, $size) as $n => $chunk) {
            $first = $chunk[0]['number'];
            $last = $chunk[array_key_last($chunk)]['number'];
            $chapters[] = new ParsedChapter(
                'Partie '.($n + 1).($first === $last ? " (page {$first})" : " (pages {$first} à {$last})"),
                $this->toHtml(array_merge(...array_column($chunk, 'lines')), null),
            );
        }

        $this->notes[] = 'PDF : aucun titre de chapitre reconnu. Le cours est découpé en '.count($chapters).' partie(s) de '.$size.' pages, à renommer ensuite.';

        return $chapters;
    }

    // ---------------------------------------------------------------- Mise en forme

    /**
     * Lignes visuelles → HTML : on recolle les lignes d'un même paragraphe et on balise les intertitres.
     * Tout le texte est échappé : aucune balise venant du PDF n'est interprétée.
     *
     * @param  list<string>  $lines
     */
    private function toHtml(array $lines, ?string $chapterNumber): string
    {
        // Largeur « pleine » d'une ligne de texte : une ligne nettement plus courte termine un paragraphe.
        $lengths = array_map('mb_strlen', $lines);
        sort($lengths);
        $fullWidth = $lengths === [] ? 0 : $lengths[(int) floor(count($lengths) * 0.9)] ?? end($lengths);

        $sub = $chapterNumber !== null ? '/^'.preg_quote($chapterNumber, '/').'((?:\.\d+)+)\.?\s+\S/u' : null;

        $genericHeadings = $this->genericSubheadings ? $this->genericSubheadingIndexes($lines, (int) $fullWidth) : [];

        // Paragraphe en cours ; un paragraphe qui commence par une puce devient un élément de liste,
        // et les éléments consécutifs forment une liste <ul>.
        $html = '';
        $paragraph = [];
        $listItems = [];
        $flushList = function () use (&$html, &$listItems): void {
            if ($listItems !== []) {
                $html .= '<ul>'.implode('', array_map(fn (string $item): string => '<li>'.e($item).'</li>', $listItems)).'</ul>';
                $listItems = [];
            }
        };
        $closeParagraph = function () use (&$html, &$paragraph, &$listItems, $flushList): void {
            if ($paragraph === []) {
                return;
            }
            $text = implode(' ', $paragraph);
            $paragraph = [];
            if (preg_match('/^'.self::BULLET.'\s*(.+)$/u', $text, $m)) {
                $listItems[] = $m[1];

                return;
            }
            $flushList();
            $html .= '<p>'.e($text).'</p>';
        };

        foreach ($lines as $index => $line) {
            $generic = isset($genericHeadings[$index]);

            $isSubheading = $generic
                || ($sub !== null && preg_match($sub, $line, $m) && mb_strlen($line) <= self::MAX_TITLE_LENGTH)
                || preg_match(self::KEYWORD_HEADING, $line);

            if ($isSubheading) {
                $closeParagraph();
                $flushList();
                // I.1.1 → h3, I.1.1.1 → h4, I.1.1.1.1 → h5, au-delà → h6 (le titre du chapitre est le h1 de la page).
                // Intitulés explicites : « 1. » → h3, « 2.1. » / « a. » / « A- » → h4, « 2.1.1. » → h5.
                $level = $generic
                    ? 'h'.match (true) {
                        (bool) preg_match('/^\d+\.\d+\.\d+/u', $line) => 5,
                        (bool) preg_match('/^(?:\d+\.\d+|[a-zA-Z]\s*[.)\-])/u', $line) => 4,
                        default => 3,
                    }
                : 'h'.min(6, 2 + (isset($m[1]) ? substr_count($m[1], '.') : 1));
                $html .= "<{$level}>".e($line)."</{$level}>";
                unset($m);

                continue;
            }

            // Une puce ouvre un nouvel élément.
            if (preg_match('/^'.self::BULLET.'\s/u', $line)) {
                $closeParagraph();
            }

            $paragraph[] = $line;

            if (mb_strlen($line) < $fullWidth * 0.7) {
                $closeParagraph();
            }
        }
        $closeParagraph();
        $flushList();

        return $html;
    }

    private function intToRoman(int $number): string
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

    /**
     * Intertitres d'un chapitre à intitulés explicites : « 1. Définition », « 2.1. … », « a. … », « A- … ».
     * Pour ne pas prendre une liste, un tableau, une formule ou une ligne de paragraphe pour un titre,
     * une ligne candidate doit :
     *   - être courte (nettement moins large qu'une ligne pleine), sans ponctuation finale,
     *     sans signe de calcul (=, +, ×, /), avec ses parenthèses fermées, et unique dans le chapitre ;
     *   - ne pas former une liste avec sa voisine : même niveau ET numéro qui monte d'un cran
     *     (« 1. Solde » suivi de « 2. Encaissements » = lignes de tableau) ;
     *   - pour « 1. », « 2. »… : suivre la numérotation des intertitres déjà retenus.
     *
     * @param  list<string>  $lines
     * @return array<int, true>
     */
    private function genericSubheadingIndexes(array $lines, int $fullWidth): array
    {
        $counts = array_count_values($lines);
        $parse = function (string $line) use ($fullWidth, $counts): ?array {
            if (mb_strlen($line) > 100 || ($fullWidth > 0 && mb_strlen($line) >= $fullWidth * 0.85)
                || ($counts[$line] ?? 0) > 1
                || preg_match('/[.;:,]$/u', $line) || preg_match('/[=+×*\/]/u', $line)
                || substr_count($line, '(') !== substr_count($line, ')')
                || ! preg_match('/^(?:(?<num>\d+(?:\.\d+)*)|(?<letter>[a-zA-Z]))\s*[.)\-]\s*\p{Lu}/u', $line, $m)) {
                return null;
            }

            if (($m['num'] ?? '') !== '') {
                $parts = explode('.', $m['num']);

                return ['kind' => 'n'.count($parts), 'value' => (int) end($parts)];
            }

            return ['kind' => ctype_upper($m['letter']) ? 'L' : 'l', 'value' => ord(strtolower($m['letter']))];
        };

        $parsed = array_map($parse, $lines);
        // Une liste monte : « 1. » puis « 2. ». Un intertitre « 2. » placé juste après la ligne
        // « 3. » d'un tableau n'en fait donc pas partie.
        $formsList = fn (?array $first, ?array $second): bool => $first !== null && $second !== null
            && $first['kind'] === $second['kind'] && $second['value'] === $first['value'] + 1;

        $accepted = [];
        $expected = 1;
        foreach ($lines as $i => $line) {
            $current = $parsed[$i];
            if ($current === null
                || $formsList($parsed[$i - 1] ?? null, $current)
                || $formsList($current, $parsed[$i + 1] ?? null)) {
                continue;
            }

            if ($current['kind'] === 'n1') {
                if ($current['value'] !== $expected) {
                    continue;
                }
                $expected++;
            }

            $accepted[$i] = true;
        }

        return $accepted;
    }

    private function romanToInt(string $roman): ?int
    {
        $values = ['I' => 1, 'V' => 5, 'X' => 10, 'L' => 50, 'C' => 100];
        $total = 0;
        $chars = str_split(strtoupper($roman));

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

    /**
     * « les-reseaux-de-zero » → « Les reseaux de zero » (titre par défaut, modifiable à l'envoi).
     */
    private function humanize(string $name): string
    {
        $title = Str::squish(str_replace(['-', '_'], ' ', $name));

        return $title === '' ? 'Cours importé' : Str::ucfirst($title);
    }
}
