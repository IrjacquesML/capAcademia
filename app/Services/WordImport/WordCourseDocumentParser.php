<?php

namespace App\Services\WordImport;

use App\Enums\QuestionType;
use App\Services\CourseImport\ChapterLabels;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Str;
use InvalidArgumentException;
use ZipArchive;

class WordCourseDocumentParser
{
    private const WORD_NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    /** Mots qui ouvrent une interrogation (titre de section ou ligne seule). */
    private const QUIZ_HEADING = '/^(?:[\dIVX]+[.)\-]\s*)?(?:interrogations?|quiz|qcm|questionnaires?|évaluations?|evaluations?|exercices?|questions?|tests?|contrôles?|controles?|devoirs?|applications?|auto-?évaluation)\b/iu';

    /** Formats d'image affichables par les navigateurs. */
    public const DISPLAYABLE_IMAGES = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp'];

    /** Préfixe interne d'une ligne d'interrogation qui porte une image. */
    private const IMAGE_LINE = "\u{1E}IMG ";

    /** Repère, dans le contenu, de l'endroit où commençait une section lue comme interrogation. */
    private const QUIZ_MARK = "\u{1F}QUIZ";

    /** Identifiants de style Word du « Titre » du document (style Title / Titre). */
    private array $titleStyleIds = ['title', 'titre'];

    /** Lignes de table des matières retirées du document en cours d'analyse. */
    private int $tocLinesRemoved = 0;

    public function parseFile(string $path, ?string $fallbackTitle = null): ParsedCourseDocument
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new InvalidArgumentException('Impossible d’ouvrir le fichier Word. Utilisez un .docx.');
        }

        $documentXml = $zip->getFromName('word/document.xml');
        $stylesXml = $zip->getFromName('word/styles.xml') ?: null;
        $numberingXml = $zip->getFromName('word/numbering.xml') ?: null;
        $relsXml = $zip->getFromName('word/_rels/document.xml.rels') ?: null;
        $rels = $this->relationshipMap(is_string($relsXml) ? $relsXml : null);
        $media = $this->extractMedia($zip, $rels);
        $zip->close();

        if (! is_string($documentXml) || $documentXml === '') {
            throw new InvalidArgumentException('Le document Word est vide ou illisible.');
        }

        // Titre de secours lisible : « les-reseaux-de-zero » → « Les reseaux de zero ».
        $fallbackTitle = $fallbackTitle === null ? null : (Str::ucfirst(Str::squish(str_replace(['-', '_'], ' ', $fallbackTitle))) ?: null);

        $parsed = $this->parseXml(
            $documentXml,
            is_string($stylesXml) ? $stylesXml : null,
            $fallbackTitle,
            is_string($numberingXml) ? $numberingXml : null,
            $rels,
        );
        $parsed->media = $media;

        return $this->resolveImages($parsed, $rels);
    }

    /**
     * Vérifie chaque image référencée :
     *  - incluse dans le fichier et dans un format affichable → conservée ;
     *  - liée à Internet (non incluse) → affichée depuis son adresse, avec un avertissement ;
     *  - format illisible par les navigateurs (EMF, WMF, TIFF…) ou introuvable → remplacée par une mention visible.
     *
     * @param  array<string, array{type: string, target: string, external?: bool}>  $rels
     */
    private function resolveImages(ParsedCourseDocument $parsed, array $rels): ParsedCourseDocument
    {
        $check = function (string $rId) use ($parsed, $rels): array {
            $media = $parsed->media[$rId] ?? null;
            if ($media !== null) {
                $extension = strtolower(pathinfo($media['name'], PATHINFO_EXTENSION));

                return in_array($extension, self::DISPLAYABLE_IMAGES, true)
                    ? ['ok', null]
                    : ['unsupported', strtoupper($extension ?: 'inconnu')];
            }

            $target = $rels[$rId]['target'] ?? '';
            if (($rels[$rId]['external'] ?? false) && preg_match('#^https?://#i', $target)) {
                return ['external', $target];
            }

            return ['missing', null];
        };

        $notice = fn (string $format): string => '<em>[Image non importée : le format '.e($format)
            .' ne s’affiche pas dans les navigateurs. Dans Word, enregistrez-la en PNG ou JPEG puis réinsérez-la.]</em>';

        foreach ($parsed->chapters as $chapter) {
            $chapter->content = (string) preg_replace_callback(
                '/<img\s[^>]*src="media:\/\/([^"]+)"[^>]*>/i',
                function (array $match) use ($check, $notice, $chapter): string {
                    [$status, $detail] = $check(html_entity_decode($match[1]));

                    return match ($status) {
                        'ok' => $match[0],
                        'external' => $this->externalImage($match[0], (string) $detail, $chapter),
                        'unsupported' => $this->dropImage($chapter, 'Image au format '.$detail.' non importée (format non affichable) : enregistrez-la en PNG ou JPEG dans Word.', $notice((string) $detail)),
                        default => $this->dropImage($chapter, 'Une image introuvable dans le fichier n’a pas pu être importée.', ''),
                    };
                },
                $chapter->content,
            );

            foreach ($chapter->questions as $question) {
                if ($question->image === null || ! str_starts_with($question->image, 'media://')) {
                    continue;
                }

                [$status, $detail] = $check(substr($question->image, 8));
                if ($status === 'external') {
                    $question->image = (string) $detail;
                    $chapter->warnings[] = 'Question « '.Str::limit($question->prompt, 50).' » : image liée à Internet, affichée tant que le lien reste en ligne.';
                } elseif ($status !== 'ok') {
                    $question->image = null;
                    $chapter->warnings[] = 'Question « '.Str::limit($question->prompt, 50).' » : image '.($detail ? 'au format '.$detail.' ' : '').'non importée (enregistrez-la en PNG ou JPEG).';
                }
            }
        }

        return $parsed;
    }

    private function externalImage(string $tag, string $url, ParsedChapter $chapter): string
    {
        $chapter->warnings[] = 'Image liée à Internet (non incluse dans le fichier) : elle ne s’affichera que tant que '.$url.' reste en ligne. Insérez-la dans le document pour la copier.';

        return (string) preg_replace('/src="media:\/\/[^"]+"/', 'src="'.e($url).'"', $tag);
    }

    private function dropImage(ParsedChapter $chapter, string $warning, string $replacement): string
    {
        $chapter->warnings[] = $warning;

        return $replacement;
    }

    /**
     * @param  array<string, array{type: string, target: string}>  $rels
     */
    public function parseXml(
        string $documentXml,
        ?string $stylesXml = null,
        ?string $fallbackTitle = null,
        ?string $numberingXml = null,
        array $rels = [],
    ): ParsedCourseDocument {
        $this->tocLinesRemoved = 0;
        $headingMap = $this->headingMapFromStyles($stylesXml);
        $converter = new WordHtmlConverter(
            $headingMap,
            $this->numberingMap($numberingXml),
            $rels,
        );
        $blocks = $this->extractBlocks($documentXml, $converter);

        if ($blocks === []) {
            throw new InvalidArgumentException('Aucun texte n’a été trouvé dans le document.');
        }

        // La table des matières du document est retirée AVANT le découpage : ses lignes « Thème 1 … 3 »
        // seraient sinon prises pour les chapitres.
        $blocks = $this->stripTableOfContents($blocks);
        if ($blocks === []) {
            throw new InvalidArgumentException('Aucun texte n’a été trouvé dans le document.');
        }

        // Repères explicites (« Thème 1 », « Chapitre 2 »…) d'abord ; sinon, les styles de titres Word.
        [$blocks, $documentTitle, $notes] = $this->explicitChapterStructure($blocks) ?? $this->normalizeStructure($blocks);
        [$blocks, $partNote] = $this->markParts($blocks);
        if ($partNote !== null) {
            $notes[] = $partNote;
        }

        $course = $this->buildCourse($blocks, $documentTitle ?? $fallbackTitle, $documentTitle !== null || $notes !== []);
        if ($this->tocLinesRemoved > 0) {
            $notes[] = 'Table des matières du document retirée (ses numéros de page n’ont pas de sens à l’écran) : un sommaire cliquable est affiché à la place.';
        }
        $course->notes = [...$notes, ...$course->notes];

        return $course;
    }

    /**
     * Repère le titre du cours et le niveau de titre utilisé pour les chapitres, sur l'ensemble du document :
     *  - un paragraphe en style « Titre » (Title) donne le titre du cours ; les chapitres sont alors le plus haut niveau de titre ;
     *  - sinon, plusieurs « Titre 1 » = un chapitre chacun (le titre du cours vient du nom du fichier) ;
     *  - sinon (un seul Titre 1) : Titre 1 = titre du cours, Titre 2 = chapitres (modèle CapAcademia).
     * Les niveaux sont ramenés à la convention interne : 2 = chapitre, 3 et plus = sections.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return array{0: list<array<string, mixed>>, 1: ?string, 2: list<string>}
     */
    private function normalizeStructure(array $blocks): array
    {
        $title = null;
        $notes = [];

        foreach ($blocks as $index => $block) {
            if ($block['list'] === null && in_array(mb_strtolower((string) ($block['style'] ?? '')), $this->titleStyleIds, true) && $block['text'] !== '') {
                $title = $block['text'];
                unset($blocks[$index]);
                break;
            }
        }
        $blocks = array_values($blocks);

        $levels = [];
        foreach ($blocks as $block) {
            if ($block['level'] > 0 && $block['list'] === null) {
                $levels[] = $block['level'];
            }
        }
        $level1Count = count(array_filter($levels, fn (int $level): bool => $level === 1));

        if ($title !== null && $levels !== []) {
            $chapterLevel = min($levels);
            $notes[] = 'Titre du cours repris du style « Titre » ; chaque « Titre '.$chapterLevel.' » devient un chapitre.';
        } elseif ($level1Count >= 2) {
            $chapterLevel = 1;
            $notes[] = 'Le document contient plusieurs « Titre 1 » : chacun devient un chapitre (le titre du cours est repris du nom du fichier).';
        } else {
            return [$blocks, $title, $notes];
        }

        foreach ($blocks as &$block) {
            if ($block['level'] > 0) {
                $block['level'] = max(2, $block['level'] - $chapterLevel + 2);
            }
        }
        unset($block);

        return [$blocks, $title, $notes];
    }

    /**
     * Retire la table des matières tapée dans le document :
     *   - paragraphes en style « TM 1 », « TOC 1 »… (table générée par Word) et l'intitulé en style « En-tête de table des matières » ;
     *   - suite d'au moins 3 lignes terminées par un numéro de page (« Thème 1 : L’entreprise ........ 3 ») ;
     *   - l'intitulé « Table des matières » / « Sommaire » / « Contents » placé juste avant.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return list<array<string, mixed>>
     */
    private function stripTableOfContents(array $blocks): array
    {
        $isTocStyle = fn (array $b): bool => (bool) preg_match(
            '/^(?:toc|tm|tdm|sommaire|tableofcontents|tabledesmatieres)\s*\d*$|^tocheading$|^entte?tedetabledesmati[eè]res$|^en-?tetedetabledesmatieres$/i',
            str_replace([' ', '-', '_'], '', (string) ($b['style'] ?? '')),
        );
        // Ligne de sommaire : texte puis numéro de page, séparés par une tabulation ou des points de suite.
        $isTocLine = fn (array $b): bool => $b['list'] === null && $b['kind'] === 'paragraph'
            && mb_strlen($b['text']) <= 200
            && (bool) preg_match('/\S.*(?:\.{3,}|…{2,}|\x{2003}|\t|\s{2,})\s*\d{1,4}\s*$/u', $b['text'].(str_contains((string) $b['innerHtml'], '&emsp;') ? "\t" : ''))
            && (bool) preg_match('/\d{1,4}\s*$/u', $b['text']);
        $isTocTitle = fn (array $b): bool => (bool) preg_match('/^(?:table\s+des\s+mati[eè]res|sommaire|contents|table\s+of\s+contents)\s*:?$/iu', trim($b['text']));

        $remove = [];
        $count = count($blocks);
        for ($i = 0; $i < $count; $i++) {
            if ($isTocStyle($blocks[$i])) {
                $remove[$i] = true;

                continue;
            }

            // Suite d'au moins 3 lignes « titre … page ».
            $j = $i;
            while ($j < $count && $isTocLine($blocks[$j])) {
                $j++;
            }
            if ($j - $i >= 3) {
                for ($k = $i; $k < $j; $k++) {
                    $remove[$k] = true;
                }
                $i = $j - 1;
            }
        }

        // Intitulé « Table des matières » juste avant une table retirée (ou seul, en style de titre).
        foreach ($blocks as $i => $block) {
            if (! isset($remove[$i]) && $isTocTitle($block) && (isset($remove[$i + 1]) || $block['level'] > 0)) {
                $remove[$i] = true;
            }
        }

        // Bloc de sommaire après l'intitulé « Table des matières » : tout ce qui suit jusqu'au premier vrai titre,
        // éléments de liste compris (« Le concept et les bases17 »), si la plupart des lignes finissent par un numéro de page.
        foreach ($blocks as $i => $block) {
            if (! $isTocTitle($block)) {
                continue;
            }
            // Ligne de sommaire : numéro de page à la fin, points de suite, ou fragment (« IX. »), quel que soit son style
            // (une conversion PDF → Word met parfois des entrées en « Titre 2 »).
            $tocLike = fn (array $b): bool => mb_strlen($b['text']) <= 250
                && (bool) preg_match('/(?:\d{1,4}\s*$|(?:\.\s?){3,}|^(?:[IVXLC]+|\d{1,3})\.?$)/u', trim($b['text']));
            $end = $i + 1;
            $misses = 0;
            while ($end < $count && $misses <= 2) {
                $like = $tocLike($blocks[$end]);
                // Un paragraphe long ou un vrai titre sans numéro de page : fin du sommaire.
                if (! $like && ($blocks[$end]['level'] > 0 || mb_strlen($blocks[$end]['text']) > 120)) {
                    break;
                }
                $misses = $like ? 0 : $misses + 1;
                $end++;
            }
            $end -= $misses; // les dernières lignes non conformes ne font pas partie du sommaire
            $entries = array_slice($blocks, $i + 1, max(0, $end - $i - 1));
            $withPage = count(array_filter($entries, $tocLike));
            if (count($entries) >= 3 && $withPage >= count($entries) * 0.5) {
                for ($k = $i; $k < $end; $k++) {
                    $remove[$k] = true;
                }
            }
        }

        $this->tocLinesRemoved += count($remove);

        return array_values(array_diff_key($blocks, $remove));
    }

    /**
     * Document qui numérote lui-même ses chapitres (« Thème 1 », « Thème 2 »… ou Chapitre, Leçon,
     * Module, Séquence, Unité, Séance) : ces intitulés sont LES chapitres, qu'ils soient en style
     * « Titre 1 », « Titre 2 » ou en simple gras. Tous les autres titres Word deviennent des
     * intertitres du chapitre en cours, avec un niveau tiré de leur numérotation (1. → h3,
     * 2.1. / a. / A- → h4, 2.1.1. → h5) plutôt que de leur style, souvent appliqué au hasard.
     *
     * Retourne null si le document ne contient pas au moins deux intitulés numérotés qui se suivent.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return array{0: list<array<string, mixed>>, 1: ?string, 2: list<string>}|null
     */
    private function explicitChapterStructure(array $blocks): ?array
    {
        $blocks = array_values($blocks);
        $titleLike = fn (array $b): bool => $b['list'] === null
            && $b['text'] !== ''
            && mb_strlen($b['text']) <= 200
            && ($b['level'] > 0 || $b['bold'] || mb_strlen($b['text']) <= 120 || $this->maxFontPt($b) >= 14);

        // 1. Intitulés « Thème 1 », « Chapitre 2 »… ; 2. à défaut, numérotation « I.1. », « I.2. », « II.1. »
        //    (document issu d'un livre ou d'un PDF : les vrais chapitres n'ont pas toujours un style de titre).
        $candidates = [];
        foreach ($blocks as $index => $block) {
            if ($titleLike($block) && ChapterLabels::match($block['text']) !== null) {
                $candidates[$index] = $block['text'];
            }
        }
        $chapterIndexes = array_flip(ChapterLabels::sequence($candidates));
        $numbered = [];

        if ($chapterIndexes === []) {
            $candidates = [];
            foreach ($blocks as $index => $block) {
                // Pas une ligne de sommaire restée dans le texte (« II.1. Introduction aux protocoles 43 », points de suite).
                $tocEntry = (bool) preg_match('/(?:\s\d{1,4}\s*$|(?:\.\s?){3,})/u', $block['text']);
                if ($titleLike($block) && mb_strlen($block['text']) <= 150 && ! $tocEntry) {
                    $candidates[$index] = $block['text'];
                }
            }
            $numbered = ChapterLabels::twoLevelSequence($candidates);
            $chapterIndexes = array_map(fn () => true, $numbered);
        }

        if ($chapterIndexes === []) {
            return null;
        }

        $first = array_key_first($chapterIndexes);
        if ($numbered === []) {
            $label = ChapterLabels::match($blocks[$first]['text'])['word'];
            $notes = ['Chapitres repérés d’après les intitulés « '.$label.' 1 », « '.$label.' 2 »… ('
                .count($chapterIndexes).' chapitres). Les autres titres du document deviennent des intertitres de ces chapitres.'];
        } else {
            $notes = ['Chapitres repérés d’après leur numérotation (« I.1. », « I.2. », « II.1. »… : '
                .count($chapterIndexes).' chapitres), quel que soit leur style Word. Les autres titres deviennent des intertitres.'];
        }

        // Parties (« Première partie … », « Troisième partie » + titre sur la ligne suivante), en mode numéroté :
        // la partie N n'est retenue que si le chapitre suivant est N.1.
        $parts = $numbered === [] ? [] : $this->numberedParts($blocks, $numbered);
        if ($parts !== []) {
            $notes[] = count($parts).' partie(s) reconnue(s) : chacune regroupe ses chapitres.';
        }
        $consumed = [];
        foreach ($parts as $index => $part) {
            if ($part['titleIndex'] !== null) {
                $consumed[$part['titleIndex']] = true;
            }
        }

        // Titre du cours : une vraie ligne de titre avant le premier chapitre (style « Titre », titre de niveau 1
        // non générique, ou ligne en gras écrite en grand) ; pas un en-tête de page en gras.
        $title = null;
        foreach ($blocks as $index => $block) {
            if ($index >= $first || isset($parts[$index])) {
                break;
            }
            $titleStyle = in_array(mb_strtolower((string) ($block['style'] ?? '')), $this->titleStyleIds, true);
            $headingOne = $block['level'] === 1 && ! preg_match('/^(?:introduction|sommaire|table\s+des\s+mati[eè]res|avant-propos|pr[ée]face)$/iu', trim($block['text']));
            $bigBold = $block['bold'] && $this->maxFontPt($block) >= 16;
            // En-tête de page recopié (« … mardi 02 juin 2026 ») : ce n'est pas le titre du cours.
            $dated = (bool) preg_match('/\b\d{1,2}\s+(?:janvier|f[ée]vrier|mars|avril|mai|juin|juillet|ao[uû]t|septembre|octobre|novembre|d[ée]cembre)\s+\d{4}\b/iu', $block['text']);
            // Un titre commence par une lettre ou un chiffre (pas « ! Licence… » : pictogramme d'encadré).
            $startsLikeTitle = (bool) preg_match('/^[\p{L}\d]/u', trim($block['text']));
            if ($block['text'] !== '' && $block['list'] === null && ! $dated && $startsLikeTitle && ($titleStyle || $headingOne || $bigBold) && mb_strlen($block['text']) <= 150) {
                $title = $block['text'];
                $consumed[$index] = true;
                break;
            }
        }

        // Niveau de style des chapitres (« Titre 2 » dans le modèle CapAcademia) : un titre non numéroté
        // garde son niveau relatif (Titre 3 → h3, Titre 4 → h4…).
        $chapterStyleLevels = array_filter(array_map(fn (int $i): int => (int) $blocks[$i]['level'], array_keys($chapterIndexes)));
        $chapterStyleLevel = $chapterStyleLevels === [] ? 1 : min($chapterStyleLevels);

        $result = [];
        $noise = 0;
        foreach ($blocks as $index => $block) {
            if (isset($consumed[$index])) {
                continue;
            }
            // Filigrane codé : un PARAGRAPHE fait d'un seul « mot » illisible (jamais un tableau).
            if ($block['kind'] === 'paragraph' && ChapterLabels::isNoise($block['text'])) {
                $noise++;

                continue;
            }

            if (isset($parts[$index])) {
                $result[] = [...$block, 'level' => 2, 'text' => $parts[$index]['title'], 'part' => true];

                continue;
            }

            // Avant la structure (mode numéroté) : en-têtes de page datés et restes de sommaire écartés ;
            // le titre « Introduction » ouvre un vrai chapitre d'introduction (hors partie).
            if ($numbered !== [] && $index < $first && ($parts === [] || $index < array_key_first($parts))) {
                $dated = (bool) preg_match('/\b\d{1,2}\s+(?:janvier|f[ée]vrier|mars|avril|mai|juin|juillet|ao[uû]t|septembre|octobre|novembre|d[ée]cembre)\s+\d{4}\b/iu', $block['text']);
                $tocResidue = preg_match('/(?:\.\s?){3,}/u', $block['text'])
                    || (mb_strlen($block['text']) <= 150 && preg_match('/\s\d{1,4}\s*$/u', $block['text']))
                    // Ligne numérotée (« VIII.2.1.4. … ») AVANT le premier chapitre : entrée de sommaire coupée.
                    || (mb_strlen($block['text']) <= 150 && preg_match('/^(?:[IVXLC]+|\d{1,3})(?:\.\d{1,3})+\.?\s*\S/u', trim($block['text'])));
                if ($dated || $tocResidue) {
                    continue;
                }
                if ($block['level'] > 0 && preg_match('/^(?:introduction|avant-propos|pr[ée]face)$/iu', trim($block['text']))) {
                    $result[] = [...$block, 'level' => 2, 'text' => Str::ucfirst(trim($block['text'])), 'explicitChapter' => true];

                    continue;
                }
            }

            $isChapter = isset($chapterIndexes[$index])
                || ($index > $first && $titleLike($block) && ($block['level'] > 0 || $block['bold'])
                    && preg_match(ChapterLabels::CLOSING, $block['text']));

            if ($isChapter) {
                [$chapterTitle, $subheading] = ChapterLabels::splitTrailingSubheading($block['text']);
                // « I.1.Les réseaux » (numéro collé) → « I.1. Les réseaux ».
                $chapterTitle = (string) preg_replace('/^((?:[IVXLC]+|\d{1,3})\.\d{1,3}\.)(?=\S)/u', '$1 ', $chapterTitle);
                $result[] = [...$block, 'level' => 2, 'text' => $chapterTitle, 'explicitChapter' => true];
                if ($subheading !== null) {
                    $result[] = $this->headingBlock($subheading, 3);
                }

                continue;
            }

            // Ligne courte, numérotée et ENTIÈREMENT en gras (« 1. Définition ») : intertitre sans style Word.
            $boldSubheading = $block['level'] === 0 && $block['list'] === null && $block['kind'] === 'paragraph'
                && mb_strlen($block['text']) <= 120
                && preg_match('/^(?:\d+(?:\.\d+)*|[a-zA-Z])\s*[.)\-]\s*\p{Lu}/u', trim($block['text']))
                && trim(str_replace('&nbsp;', '', strip_tags((string) preg_replace('#<strong\b[^>]*>.*?</strong>#su', '', $block['innerHtml'])))) === '';

            // Mode numéroté : « I.1.2. » en grand ou en titre est un intertitre même sans style.
            $numberedSubheading = $numbered !== [] && $block['list'] === null && mb_strlen($block['text']) <= 150
                && preg_match('/^(?:[IVXLC]+|\d{1,3})(?:\.\d{1,3}){2,}\.?\s*\S/u', trim($block['text']));

            if ($block['level'] > 0 || $boldSubheading || $numberedSubheading) {
                $level = ($numbered !== [] ? $this->levelFromDepth($block['text']) : null)
                    ?? $this->levelFromNumbering($block['text'])
                    ?? max(3, min(6, 2 + $block['level'] - $chapterStyleLevel));
                $previousLevel = $block['level'];
                $block['level'] = $level;
                // On garde les attributs du titre d'origine (alignement, couleur) en changeant seulement la balise.
                $block['html'] = $previousLevel > 0 && preg_match('#^<h\d#', (string) $block['html'])
                    ? (string) preg_replace(['#^<h\d#', '#</h\d>$#'], ["<h{$level}", "</h{$level}>"], (string) $block['html'])
                    : "<h{$level}>".($block['innerHtml'] !== '' ? $block['innerHtml'] : e($block['text']))."</h{$level}>";
            }

            $result[] = $block;
        }

        if ($noise > 0) {
            $notes[] = $noise.' ligne(s) illisible(s) ignorée(s) (filigrane ou texte codé, souvent laissé par une conversion PDF → Word).';
        }

        return [$result, $title, $notes];
    }

    /**
     * Parties d'un document à chapitres numérotés : « Première partie Le concept… » (titre dans la même ligne)
     * ou « Troisième partie » suivie de son titre sur la ligne suivante. Numérotation 1, 2, 3… sans saut ;
     * la partie N doit précéder le chapitre N.1.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @param  array<int, array{major: int, number: string}>  $chapters
     * @return array<int, array{title: string, titleIndex: ?int}> index du bloc → partie
     */
    private function numberedParts(array $blocks, array $chapters): array
    {
        $found = [];
        $expected = 1;
        $roman = ! ctype_digit(explode('.', (string) reset($chapters)['number'])[0]);

        foreach ($blocks as $index => $block) {
            if ($block['list'] !== null || mb_strlen($block['text']) > 150 || ($part = ChapterLabels::part($block['text'])) === null || $part['number'] !== $expected) {
                continue;
            }

            // Le chapitre qui suit doit être N.1.
            $next = null;
            foreach ($chapters as $chapterIndex => $chapter) {
                if ($chapterIndex > $index) {
                    $next = $chapter;
                    break;
                }
            }
            if ($next === null || $next['major'] !== $expected) {
                continue;
            }

            $title = $part['title'];
            $titleIndex = null;
            if ($title === '' && isset($blocks[$index + 1]) && ! isset($chapters[$index + 1]) && mb_strlen($blocks[$index + 1]['text']) <= 120) {
                $title = $blocks[$index + 1]['text'];
                $titleIndex = $index + 1;
            }

            $prefix = $roman ? ChapterLabels::toRoman($expected) : (string) $expected;
            $found[$index] = ['title' => $title === '' ? 'Partie '.$expected : $prefix.'. '.Str::ucfirst($title), 'titleIndex' => $titleIndex];
            $expected++;
        }

        return $found;
    }

    /**
     * Mode numéroté : « I.1.2. » → h3, « I.1.2.1. » → h4, au-delà → h5 ; sinon null.
     */
    private function levelFromDepth(string $text): ?int
    {
        if (! preg_match('/^(?:[IVXLC]+|\d{1,3})((?:\.\d{1,3}){2,})\.?\s*\S/u', trim($text), $m)) {
            return null;
        }

        return min(5, 1 + substr_count($m[1], '.'));
    }

    /**
     * Plus grande taille de police (en points) écrite dans le paragraphe, d'après son HTML.
     *
     * @param  array<string, mixed>  $block
     */
    private function maxFontPt(array $block): float
    {
        preg_match_all('/font-size:\s*([\d.]+)pt/i', (string) ($block['innerHtml'] ?? ''), $m);

        return $m[1] === [] ? 0.0 : (float) max(array_map('floatval', $m[1]));
    }

    /**
     * « 1. » → 3, « 2.1. », « a. », « A- » → 4, « 2.1.1. » → 5 ; sans numéro → null (le style décide).
     */
    private function levelFromNumbering(string $text): ?int
    {
        $text = trim($text);

        return match (true) {
            (bool) preg_match('/^\d+\.\d+\.\d+/u', $text) => 5,
            (bool) preg_match('/^\d+\.\d+/u', $text) => 4,
            (bool) preg_match('/^[a-zA-Z]\s*[.)\-]\s*\S/u', $text) => 4,
            (bool) preg_match('/^\d+\s*[.)\-]\s*\S/u', $text) => 3,
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function headingBlock(string $text, int $level): array
    {
        return [
            'kind' => 'paragraph',
            'level' => $level,
            'text' => $text,
            'html' => "<h{$level}>".e($text)."</h{$level}>",
            'innerHtml' => e($text),
            'bold' => true,
            'list' => null,
            'style' => null,
        ];
    }

    /**
     * Parties : quand les titres de niveau « chapitre » sont en fait des parties qui regroupent
     * les titres du niveau inférieur, on ne les prend PAS pour des chapitres.
     * Retenu seulement sur des indices nets, pour ne rien changer aux documents habituels :
     *   - « Première partie … », « 2e partie … », « Partie 3 … » ;
     *   - « I. … » / « 1. … » suivi de titres « I.1 … » / « 1.1 … ».
     * Au moins deux titres concernés, 80 % des titres de ce niveau, et des titres en dessous.
     * Les parties gardent le niveau 2 avec part = true ; le niveau inférieur devient celui des chapitres.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return array{0: list<array<string, mixed>>, 1: ?string}
     */
    private function markParts(array $blocks): array
    {
        $headings = array_filter($blocks, fn (array $b): bool => $b['list'] === null && $b['text'] !== '' && $b['level'] > 0);
        $chapterLevel = array_values(array_filter($headings, fn (array $b): bool => $b['level'] === 2));
        $below = array_values(array_filter($headings, fn (array $b): bool => $b['level'] === 3));

        if (count($chapterLevel) < 2 || $below === []) {
            return [$blocks, null];
        }

        $belowTexts = array_map(fn (array $b): string => $b['text'], $below);
        $isPart = function (string $text) use ($belowTexts): bool {
            if (preg_match('/^(?:[\p{L}\d]+\s+partie|partie\s+\S+)\b/iu', $text)) {
                return true;
            }
            if (preg_match('/^([IVXLC]+|\d{1,2})[.)]\s+\D/u', $text, $m)) {
                foreach ($belowTexts as $below) {
                    if (str_starts_with($below, $m[1].'.1')) {
                        return true;
                    }
                }
            }

            return false;
        };

        $parts = count(array_filter($chapterLevel, fn (array $b): bool => $isPart($b['text'])));
        if ($parts < 2 || $parts < count($chapterLevel) * 0.8) {
            return [$blocks, null];
        }

        foreach ($blocks as &$block) {
            if ($block['level'] === 2 && $block['list'] === null) {
                $block['part'] = true;
            } elseif ($block['level'] >= 3) {
                $block['level']--;
            }
        }
        unset($block);

        return [$blocks, 'Le document est organisé en '.$parts.' parties : chaque partie regroupe ses chapitres (titres du niveau inférieur).'];
    }

    /**
     * @return array<string, int>
     */
    private function headingMapFromStyles(?string $stylesXml): array
    {
        $map = [];

        if ($stylesXml === null || $stylesXml === '') {
            return $map;
        }

        $dom = $this->loadDom($stylesXml);
        $xpath = $this->xpath($dom);

        foreach ($xpath->query('//w:style') as $style) {
            if (! $style instanceof DOMElement) {
                continue;
            }

            $styleId = $style->getAttribute('w:styleId');
            if ($styleId === '') {
                continue;
            }

            $nameNode = $xpath->query('./w:name', $style)->item(0);
            $name = $nameNode instanceof DOMElement ? mb_strtolower($nameNode->getAttribute('w:val')) : '';
            if (in_array($name, ['title', 'titre'], true) || preg_match('/^(?:title|titre)$/i', $styleId)) {
                $this->titleStyleIds[] = mb_strtolower($styleId);

                continue;
            }

            $level = null;
            $outline = $xpath->query('.//w:outlineLvl', $style)->item(0);
            if ($outline instanceof DOMElement && $outline->hasAttribute('w:val')) {
                $level = ((int) $outline->getAttribute('w:val')) + 1;
            } elseif (preg_match('/(?:heading|titre)\s*([1-6])/i', $styleId, $match)) {
                $level = (int) $match[1];
            }

            if ($level !== null && $level >= 1 && $level <= 6) {
                $map[$styleId] = $level;
            }
        }

        return $map;
    }

    /**
     * @return list<array{
     *     kind: string,
     *     level: int,
     *     text: string,
     *     html: string,
     *     innerHtml: string,
     *     bold: bool,
     *     list: ?array{numId: int, ilvl: int, ordered: bool, format: string}
     * }>
     */
    private function extractBlocks(string $documentXml, WordHtmlConverter $converter): array
    {
        $dom = $this->loadDom($documentXml);
        $xpath = $this->xpath($dom);
        $blocks = [];

        foreach ($this->bodyNodes($xpath) as $node) {
            $block = $converter->convertBlock($xpath, $node);
            if ($block['text'] === '' && $block['html'] === '' && $block['innerHtml'] === '') {
                continue;
            }
            $blocks[] = $block;
        }

        return $blocks;
    }

    /**
     * @return list<DOMElement>
     */
    private function bodyNodes(DOMXPath $xpath): array
    {
        $nodes = [];
        foreach ($xpath->query('//w:body/*') as $child) {
            if ($child instanceof DOMElement) {
                $this->collectBodyNodes($child, $nodes);
            }
        }

        return $nodes;
    }

    /**
     * @param  list<DOMElement>  $nodes
     */
    private function collectBodyNodes(DOMElement $node, array &$nodes): void
    {
        $name = $node->localName;
        if ($name === 'p' || $name === 'tbl') {
            $nodes[] = $node;

            return;
        }

        if ($name !== 'sdt') {
            return;
        }

        // Table des matières automatique de Word (bloc « Table of Contents ») : numéros de page sans
        // objet à l'écran ; un sommaire cliquable la remplace.
        foreach ($node->getElementsByTagNameNS(self::WORD_NS, 'docPartGallery') as $gallery) {
            if (stripos($gallery->getAttributeNS(self::WORD_NS, 'val') ?: $gallery->getAttribute('w:val'), 'table of contents') !== false) {
                $this->tocLinesRemoved++;

                return;
            }
        }

        foreach ($node->getElementsByTagNameNS(self::WORD_NS, 'sdtContent') as $content) {
            foreach ($content->childNodes as $child) {
                if ($child instanceof DOMElement) {
                    $this->collectBodyNodes($child, $nodes);
                }
            }
        }
    }

    /**
     * @param  list<array{
     *     kind: string,
     *     level: int,
     *     text: string,
     *     html: string,
     *     innerHtml: string,
     *     bold: bool,
     *     list: ?array{numId: int, ilvl: int, ordered: bool, format: string}
     * }>  $blocks
     */
    private function buildCourse(array $blocks, ?string $fallbackTitle, bool $titleKnown = false): ParsedCourseDocument
    {
        $title = $fallbackTitle ?: 'Cours importé';
        // Titres numérotés « 1. … », « 2. … » : ce sont des chapitres s'ils représentent la majorité des titres de ce niveau.
        $chapterHeadings = array_values(array_filter(
            $blocks,
            fn (array $b): bool => $b['level'] === 2 && $b['list'] === null && ! $this->isExplicitChapterTitle($b['text']),
        ));
        $numberedChapters = count($chapterHeadings) >= 2
            && count(array_filter($chapterHeadings, fn (array $b): bool => $this->isNumberedSubheading($b['text']) && ! $this->isSubNumbering($b['text'])))
                >= count($chapterHeadings) / 2;
        $warnings = [];
        $descriptionParts = [];
        $chapters = [];
        $sections = []; // parties : list<array{title: string, introduction: string}>
        $current = null;
        $inQuiz = false;
        $preface = true;
        $titleTaken = $titleKnown;
        $openLists = [];
        $quizListCounters = [];

        $closeListsUntil = function (?int $untilIlvl) use (&$openLists, &$current): void {
            if ($current === null) {
                $openLists = [];

                return;
            }

            while ($openLists !== []) {
                $last = $openLists[array_key_last($openLists)];
                if ($untilIlvl !== null && $last['ilvl'] < $untilIlvl) {
                    break;
                }
                $current['content'] .= '</li></'.($last['ordered'] ? 'ol' : 'ul').'>';
                array_pop($openLists);
            }
        };

        $flushList = function () use ($closeListsUntil): void {
            $closeListsUntil(null);
        };

        // Ouvre une « section interrogation » : repère dans le contenu + texte d'origine mis de côté.
        $openQuizSegment = function (string $headingHtml) use (&$current): void {
            $current['quizHtml'] ??= [];
            $n = count($current['quizHtml']);
            $current['quizHtml'][$n] = $headingHtml;
            $current['content'] .= self::QUIZ_MARK.$n.self::QUIZ_MARK;
        };

        $flush = function () use (&$chapters, &$current, &$sections, $flushList): void {
            $flushList();
            if ($current === null) {
                return;
            }

            [$questions, $warnings] = $this->parseQuestions($current['quizLines']);
            // Section prise pour une interrogation (titre contenant « évaluation », lignes « 1. … ») mais sans
            // AUCUNE question valide : c'était du contenu. On le remet à sa place au lieu de le perdre.
            $restore = $questions === [];
            foreach ($current['quizHtml'] ?? [] as $n => $html) {
                $current['content'] = str_replace(self::QUIZ_MARK.$n.self::QUIZ_MARK, $restore ? $html : '', $current['content']);
            }
            $current['content'] = trim($current['content']);
            if ($current['content'] === '') {
                $warnings[] = 'Chapitre sans contenu : il faudra le compléter.';
            }
            $chapters[] = new ParsedChapter($current['title'], $current['content'], $questions, $warnings, $sections === [] ? null : array_key_last($sections));
            $current = null;
        };

        // Mode « intitulés explicites » : seuls les blocs marqués sont des chapitres ; un paragraphe
        // « Introduction » ou « Présentation » à l'intérieur d'un thème reste du contenu.
        $explicitMode = array_filter($blocks, fn (array $b): bool => ! empty($b['explicitChapter'])) !== [];

        foreach ($blocks as $block) {
            $text = $block['text'];
            $level = $block['level'];

            // Titre de partie : ferme le chapitre en cours ; le texte qui suit, jusqu'au premier chapitre,
            // est l'introduction de la partie.
            if (! empty($block['part'])) {
                $flush();
                $preface = false;
                $inQuiz = false;
                $sections[] = ['title' => $text, 'introduction' => ''];

                continue;
            }

            // Avant le premier chapitre d'une partie : texte ET intertitres (« Introduction ») forment l'introduction
            // de la partie, au lieu de créer un chapitre de fortune.
            if ($current === null && $sections !== [] && $level !== 2 && $level !== 1 && empty($block['explicitChapter'])) {
                $sections[array_key_last($sections)]['introduction'] .= $block['html'];

                continue;
            }
            $explicitChapterTitle = $explicitMode
                ? ! empty($block['explicitChapter'])
                : $block['list'] === null && $this->isExplicitChapterTitle($text);

            if ($explicitChapterTitle && $level === 0) {
                $level = 2;
            }

            // Intertitre numéroté (« VIII.1.2.4. Cible d’évaluation ») d'un document structuré : du contenu,
            // jamais le début d'une interrogation, même s'il contient « évaluation ».
            $isQuizHeading = ! ($explicitMode && preg_match('/^(?:[IVXLC]+|\d{1,3})(?:\.\d{1,3}){2,}\.?\s*\S/u', trim($text)))
                && $this->isQuizHeading($block, $level);
            if ($isQuizHeading) {
                $quizListCounters = [];
            }

            // Une nouvelle section (titre non lié à l'interrogation) termine l'interrogation en cours.
            if ($inQuiz && $level >= 3 && ! $isQuizHeading && ! $this->isAnswerKeyHeading($text)) {
                $inQuiz = false;
            }

            if ($inQuiz && $block['list'] !== null) {
                $list = $block['list'];
                $counterKey = $list['numId'].':'.$list['ilvl'];
                $quizListCounters[$counterKey] = ($quizListCounters[$counterKey] ?? 0) + 1;
                $format = $list['format'];

                if (in_array($format, ['lowerletter', 'upperletter', 'decimal', 'decimalzero', 'lowerroman', 'upperroman'], true)) {
                    $text = $this->numberedListMarker($format, $quizListCounters[$counterKey]).$text;
                } elseif ($format === 'bullet') {
                    $text = '- '.$text;
                }
            }

            if ($level === 1) {
                if (! $titleTaken && $current === null && $chapters === []) {
                    $title = $text;
                    $titleTaken = true;

                    continue;
                }
                $level = $this->isNumberedSubheading($text) && ! $explicitChapterTitle ? 3 : 2;
            }

            if ($level === 2 && $this->isNumberedSubheading($text) && ! $explicitChapterTitle
                && ($this->isSubNumbering($text) || ! $numberedChapters)) {
                $level = 3;
            }

            if ($level === 2) {
                $flush();
                $preface = false;
                $current = [
                    'title' => $text,
                    'content' => '',
                    'quizLines' => [],
                ];
                $inQuiz = false;

                continue;
            }

            if ($isQuizHeading) {
                if ($current === null) {
                    $current = ['title' => 'Chapitre 1', 'content' => '', 'quizLines' => []];
                }
                $flushList();
                $openQuizSegment($block['html']);
                $inQuiz = true;

                continue;
            }

            if ($preface && $current === null) {
                $descriptionParts[] = $text;

                continue;
            }

            if ($current === null) {
                $current = ['title' => 'Chapitre 1', 'content' => '', 'quizLines' => []];
                $preface = false;
            }

            if ($inQuiz || $this->looksLikeQuestionStart($text)) {
                $flushList();
                if (! $inQuiz) {
                    $openQuizSegment('');
                }
                // Texte d'origine mis de côté : rendu au chapitre si aucune question valide n'en sort.
                $current['quizHtml'][array_key_last($current['quizHtml'])] .= $block['html'];
                if ($this->looksLikeQuestionStart($text)) {
                    $questionCounterKey = $block['list'] !== null && in_array(
                        $block['list']['format'],
                        ['decimal', 'decimalzero'],
                        true,
                    ) ? $block['list']['numId'].':'.$block['list']['ilvl'] : null;
                    $quizListCounters = $questionCounterKey !== null
                        ? [$questionCounterKey => $quizListCounters[$questionCounterKey] ?? 1]
                        : [];
                }
                $inQuiz = true;
                if ($text !== '') {
                    $current['quizLines'][] = $block['bold'] && ! str_contains($text, '*') ? $text.' *' : $text;
                }
                // Image d'une question (schéma, carte…) : rattachée à la question en cours.
                if (preg_match_all('/<img\s[^>]*src="(media:\/\/[^"]+)"/i', (string) $block['innerHtml'], $images)) {
                    foreach ($images[1] as $src) {
                        $current['quizLines'][] = self::IMAGE_LINE.html_entity_decode($src);
                    }
                }

                continue;
            }

            if ($block['kind'] === 'table') {
                $flushList();
                $current['content'] .= $block['html'];

                continue;
            }

            if ($block['list'] !== null) {
                $ilvl = $block['list']['ilvl'];
                $ordered = $block['list']['ordered'];
                $numId = $block['list']['numId'];
                $closeListsUntil($ilvl + 1);

                $top = $openLists === [] ? null : $openLists[array_key_last($openLists)];
                if ($top !== null && $top['ilvl'] === $ilvl && ($top['numId'] !== $numId || $top['ordered'] !== $ordered)) {
                    $closeListsUntil($ilvl);
                    $top = $openLists === [] ? null : $openLists[array_key_last($openLists)];
                }

                if ($top === null || $top['ilvl'] < $ilvl) {
                    $tag = $ordered ? 'ol' : 'ul';
                    $type = match ($block['list']['format']) {
                        'lowerletter' => ' type="a"',
                        'upperletter' => ' type="A"',
                        'lowerroman' => ' type="i"',
                        'upperroman' => ' type="I"',
                        default => '',
                    };
                    $current['content'] .= '<'.$tag.$type.'><li>'.$block['innerHtml'];
                    $openLists[] = ['ilvl' => $ilvl, 'ordered' => $ordered, 'numId' => $numId];
                } else {
                    $current['content'] .= '</li><li>'.$block['innerHtml'];
                }

                continue;
            }

            $flushList();
            // Première ligne qui répète simplement le titre du chapitre (« Introduction » sous « Introduction ») : ignorée.
            if ($current['content'] === '' && Str::lower(trim($text)) === Str::lower(trim($current['title']))) {
                continue;
            }
            $current['content'] .= $block['html'];
        }

        $flush();

        if ($chapters === []) {
            throw new InvalidArgumentException('Aucun chapitre (Titre 2) n’a été détecté dans le document.');
        }

        $description = trim(implode("\n\n", $descriptionParts));

        return new ParsedCourseDocument(
            title: $title,
            description: $description !== '' ? $description : null,
            chapters: $chapters,
            sections: array_map(fn (array $s): ParsedSection => new ParsedSection($s['title'], trim($s['introduction'])), $sections),
        );
    }

    /**
     * Lit les lignes d'interrogation d'un chapitre.
     *
     * Bonne réponse reconnue : « * » ou « (juste) » sur la proposition, proposition en gras,
     * ligne « Réponse : b » (lettre ou texte de la proposition), « Vrai ou faux » suivi de « Réponse : Vrai »,
     * ou corrigé groupé en fin d'interrogation (« Corrigé : 1-b ; 2-a »).
     * Sans propositions, « Réponse : … » donne une question à réponse écrite.
     *
     * @param  list<string>  $lines
     * @return array{0: list<ParsedQuestion>, 1: list<string>}
     */
    private function parseQuestions(array $lines): array
    {
        $raw = [];
        $current = null;
        $key = [];
        $keyMode = false;
        $warnings = [];

        $push = function () use (&$raw, &$current): void {
            if ($current !== null && trim($current['prompt']) !== '') {
                $raw[] = $current;
            }
            $current = null;
        };

        foreach ($lines as $line) {
            if (str_starts_with($line, self::IMAGE_LINE)) {
                if ($current !== null && ! $keyMode) {
                    $current['image'] ??= substr($line, strlen(self::IMAGE_LINE));
                }

                continue;
            }

            $line = trim($line);
            if ($line === '') {
                continue;
            }

            // Corrigé groupé : « Corrigé : 1-b ; 2-a », ou un titre « Corrigé » suivi de lignes « 1. b ».
            if (preg_match('/^(?:corrig[ée]s?|r[ée]ponses|solutions?|cl[ée](?:\s+de\s+correction)?|bonnes\s+r[ée]ponses)\b[^:\-–]{0,30}[:\-–]?\s*(.*)$/iu', $line, $match)) {
                $pairs = $this->answerKeyPairs(trim($match[1]));
                if (trim($match[1]) === '' || $pairs !== []) {
                    $push();
                    $keyMode = true;
                    $key = $pairs + $key;

                    continue;
                }
            }

            if ($keyMode) {
                $key = $this->answerKeyPairs($line) + $key;

                continue;
            }

            if (preg_match('/^(?:Q(?:uestion)?\s*)?(?:(\d+)\s*[\.\):\-–]\s*|Q\s*[\.:]\s*)(.+)$/iu', $line, $match)) {
                $push();
                $current = [
                    'number' => $match[1] !== '' ? (int) $match[1] : count($raw) + 1,
                    'prompt' => trim($match[2]),
                    'choices' => [],
                    'answers' => [],
                    'image' => null,
                ];

                continue;
            }

            if ($current === null) {
                continue;
            }

            if (preg_match('/^(?:la\s+)?(?:bonnes?\s+)?r[ée]ponses?(?:\s+(?:correctes?|justes?|attendues?|exactes?))?\s*[:\-–]\s*(.+)$/iu', $line, $match)) {
                $current['answers'][] = trim($match[1]);

                continue;
            }

            $letter = null;
            $rawChoice = null;
            if (preg_match('/^[\(\[]?([a-z]{1,4})[\)\.\]]\s*(.+)$/iu', $line, $match)) {
                $letter = mb_strlen($match[1]) === 1 ? mb_strtolower($match[1]) : null;
                $rawChoice = $match[2];
            } elseif (preg_match('/^[-•–]\s+(.+)$/u', $line, $match) || preg_match('/^A[\.:]\s*(.+)$/iu', $line, $match)) {
                $rawChoice = $match[1];
            }

            if ($rawChoice !== null) {
                [$label, $correct] = $this->normalizeChoice($rawChoice);
                $current['choices'][] = ['label' => $label, 'is_correct' => $correct, 'letter' => $letter];

                continue;
            }

            // Énoncé sur plusieurs lignes : on complète la question tant qu'aucune proposition n'a commencé.
            if ($current['choices'] === [] && $current['answers'] === []) {
                $current['prompt'] .= ' '.rtrim($line, ' *');
            }
        }

        $push();

        foreach ($raw as &$question) {
            if ($question['answers'] === [] && isset($key[$question['number']])) {
                $question['answers'][] = $key[$question['number']];
            }
        }
        unset($question);

        $questions = [];

        foreach ($raw as $question) {
            $prompt = trim($question['prompt']);
            $label = 'Question '.$question['number'].' « '.Str::limit($prompt, 60).' »';
            $choices = $question['choices'];

            if ($choices !== [] && $question['answers'] !== []) {
                foreach ($question['answers'] as $answer) {
                    foreach ($this->splitAnswer($answer) as $token) {
                        $index = $this->matchChoice($choices, $token);
                        if ($index === null) {
                            $warnings[] = $label.' : la réponse « '.$token.' » ne correspond à aucune proposition.';
                        } else {
                            $choices[$index]['is_correct'] = true;
                        }
                    }
                }
            }

            if ($choices === [] && $question['answers'] !== []) {
                $isTrue = $this->trueFalseAnswer($prompt, $question['answers']);
                $questions[] = $isTrue !== null
                    ? new ParsedQuestion(
                        prompt: $prompt,
                        type: QuestionType::MultipleChoice,
                        choices: [
                            ['label' => 'Vrai', 'is_correct' => $isTrue],
                            ['label' => 'Faux', 'is_correct' => ! $isTrue],
                        ],
                        image: $question['image'],
                    )
                    : new ParsedQuestion(
                        prompt: $prompt,
                        type: QuestionType::Text,
                        accepted: array_values(array_filter(array_map('trim', $question['answers']))),
                        image: $question['image'],
                    );

                continue;
            }

            if ($choices === []) {
                $warnings[] = $label.' ignorée : ni propositions ni réponse (ajoutez des propositions a), b)… ou une ligne « Réponse : … »).';

                continue;
            }

            if (count($choices) < 2) {
                $warnings[] = $label.' ignorée : il faut au moins deux propositions.';

                continue;
            }

            if (! collect($choices)->contains(fn (array $choice): bool => $choice['is_correct'])) {
                $warnings[] = $label.' ignorée : aucune bonne réponse indiquée (mettez « * » après la bonne proposition, ou une ligne « Réponse : b »).';

                continue;
            }

            $questions[] = new ParsedQuestion(
                prompt: $prompt,
                type: QuestionType::MultipleChoice,
                choices: array_map(fn (array $choice): array => [
                    'label' => $choice['label'],
                    'is_correct' => $choice['is_correct'],
                ], $choices),
                image: $question['image'],
            );
        }

        return [$questions, $warnings];
    }

    /**
     * « 1-b ; 2-a », « 1. b, 2. c », « 3 : Vrai » → [1 => 'b', 2 => 'a', 3 => 'Vrai'].
     *
     * @return array<int, string>
     */
    private function answerKeyPairs(string $text): array
    {
        $pairs = [];
        preg_match_all('/(\d+)\s*[\-\.\):=–]?\s*((?:[a-z](?:\s*(?:,|et|&)\s*[a-z])*)|vrai|faux)(?![\p{L}])/iu', $text, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $pairs[(int) $match[1]] = trim($match[2]);
        }

        return $pairs;
    }

    /**
     * « b » → [b] ; « b et c » / « b, c » → [b, c] ; « Kinshasa » → [Kinshasa].
     *
     * @return list<string>
     */
    private function splitAnswer(string $answer): array
    {
        $answer = trim($answer, " \t.");

        if (preg_match('/^[a-z](?:\s*(?:,|;|et|&|\s)\s*[a-z])+$/iu', $answer)) {
            return array_values(array_filter(preg_split('/\s*(?:,|;|\bet\b|&|\s)\s*/iu', $answer) ?: []));
        }

        return [$answer];
    }

    /**
     * Retrouve la proposition désignée par une lettre (« b ») ou par son texte.
     *
     * @param  list<array{label: string, is_correct: bool, letter: ?string}>  $choices
     */
    private function matchChoice(array $choices, string $token): ?int
    {
        $normalized = $this->normalizeAnswer($token);

        if (mb_strlen($normalized) === 1 && preg_match('/^[a-z]$/', $normalized)) {
            foreach ($choices as $index => $choice) {
                if ($choice['letter'] === $normalized) {
                    return $index;
                }
            }

            $index = ord($normalized) - ord('a');

            return isset($choices[$index]) ? $index : null;
        }

        foreach ($choices as $index => $choice) {
            if ($this->normalizeAnswer($choice['label']) === $normalized) {
                return $index;
            }
        }

        return null;
    }

    /**
     * Vrai/Faux : « Vrai ou faux : … » avec « Réponse : Vrai » → true / false ; sinon null.
     *
     * @param  list<string>  $answers
     */
    private function trueFalseAnswer(string $prompt, array $answers): ?bool
    {
        if (count($answers) !== 1) {
            return null;
        }

        $answer = $this->normalizeAnswer($answers[0]);
        $asksTrueFalse = (bool) preg_match('/vrai\s+ou\s+faux|vrai\s*\/\s*faux|\(\s*v\s*\/\s*f\s*\)/iu', $prompt);

        return match (true) {
            $answer === 'vrai' || ($asksTrueFalse && $answer === 'v') => true,
            $answer === 'faux' || ($asksTrueFalse && $answer === 'f') => false,
            default => null,
        };
    }

    private function normalizeAnswer(string $value): string
    {
        return Str::of($value)->trim(" \t.;:")->squish()->lower()->ascii()->toString();
    }

    /**
     * @return array{0: string, 1: bool}
     */
    private function normalizeChoice(string $raw): array
    {
        $correct = false;
        $label = trim($raw);

        if (preg_match('/\((?:juste|correcte?|vrai)\)\s*$/iu', $label)) {
            $correct = true;
            $label = trim(preg_replace('/\((?:juste|correcte?|vrai)\)\s*$/iu', '', $label) ?? $label);
        }

        if (str_starts_with($label, '*')) {
            $correct = true;
            $label = ltrim($label, "* \t");
        }

        if (str_ends_with($label, '*')) {
            $correct = true;
            $label = rtrim($label, "* \t");
        }

        if (preg_match('/^\[x\]\s*/i', $label)) {
            $correct = true;
            $label = trim(preg_replace('/^\[x\]\s*/i', '', $label) ?? $label);
        }

        return [$label, $correct];
    }

    private function looksLikeQuestionStart(string $text): bool
    {
        if (preg_match('/^(?:Question\s*\d+|Q[\.:])\s*/iu', $text)) {
            return true;
        }

        if (! preg_match('/^\d+[\.\)]\s+(.+)$/iu', $text, $match)) {
            return false;
        }

        return (bool) preg_match(
            '/\?|^(?:quel(?:le)?s?|qui|que|quoi|où|quand|comment|pourquoi|combien|citez|nommez|donnez|expliquez|décrivez|indiquez|précisez|comparez|calculez|déterminez|vrai|faux)\b/iu',
            trim($match[1]),
        );
    }

    private function isNumberedSubheading(string $text): bool
    {
        return (bool) preg_match('/^(?:\(?[a-z]\)|[a-z][.)]|\(?\d+(?:\.\d+)*[.)]?)\s+/iu', $text);
    }

    /**
     * Numérotation de sous-section : « 1.2 », « a) », « b. ».
     */
    private function isSubNumbering(string $text): bool
    {
        return (bool) preg_match('/^(?:\(?\d+\.\d+|\(?[a-z]\)|[a-z][.)]\s)/iu', $text);
    }

    /**
     * Début d'interrogation : un titre de section (« Interrogation », « Exercices », « QCM »…)
     * ou une courte ligne seule du même type (en gras, ou terminée par « : »).
     *
     * @param  array<string, mixed>  $block
     */
    private function isQuizHeading(array $block, int $level): bool
    {
        $text = $block['text'];
        if ($block['list'] !== null || $text === '' || str_contains($text, '?')) {
            return false;
        }

        if ($level >= 3) {
            return (bool) preg_match('/interro|quiz|qcm|questionnaire|évaluation|evaluation/iu', $text)
                || (bool) preg_match(self::QUIZ_HEADING, $text);
        }

        if ($level === 0 && mb_strlen($text) <= 60 && preg_match(self::QUIZ_HEADING, $text)) {
            return $block['bold'] || str_ends_with(rtrim($text), ':') || count(preg_split('/\s+/u', $text) ?: []) <= 3;
        }

        return false;
    }

    private function isAnswerKeyHeading(string $text): bool
    {
        return (bool) preg_match('/^(?:corrig[ée]s?|r[ée]ponses|solutions?|cl[ée]\b|bonnes\s+r[ée]ponses)/iu', trim($text));
    }

    private function isExplicitChapterTitle(string $text): bool
    {
        return (bool) preg_match(
            '/^(?:(?:\d+(?:\.\d+)*|[IVXLCDM]+)[.)\-:]?\s*)?(?:chapitre|chapter|module|partie|part|leçon|lecon|lesson|section)\b/iu',
            $text,
        ) || (bool) preg_match(
            '/^(?:(?:\d+|[IVXLCDM]+)[.)\-:]\s*)?(?:introduction|conclusion|objectifs?|généralités|generalites|fondements|présentation|presentation)\b/iu',
            $text,
        );
    }

    private function looksLikeAnswer(string $text): bool
    {
        return (bool) preg_match('/^(?:[\(\[]?[a-z]+[\)\.\]]\s+|[-•]\s+|A[\.:]\s+|R(?:éponse|eponse)?\s*[:\-])/iu', $text);
    }

    private function numberedListMarker(string $format, int $number): string
    {
        $marker = match ($format) {
            'lowerletter' => $this->alphabeticNumber($number),
            'upperletter' => strtoupper($this->alphabeticNumber($number)),
            'lowerroman' => strtolower($this->romanNumber($number)),
            'upperroman' => $this->romanNumber($number),
            'decimalzero' => str_pad((string) $number, 2, '0', STR_PAD_LEFT),
            default => (string) $number,
        };

        return $format === 'decimal' || $format === 'decimalzero'
            ? $marker.'. '
            : $marker.') ';
    }

    private function alphabeticNumber(int $number): string
    {
        $label = '';
        while ($number > 0) {
            $number--;
            $label = chr(97 + ($number % 26)).$label;
            $number = intdiv($number, 26);
        }

        return $label;
    }

    private function romanNumber(int $number): string
    {
        $values = [1000 => 'M', 900 => 'CM', 500 => 'D', 400 => 'CD', 100 => 'C', 90 => 'XC', 50 => 'L', 40 => 'XL', 10 => 'X', 9 => 'IX', 5 => 'V', 4 => 'IV', 1 => 'I'];
        $result = '';

        foreach ($values as $value => $symbol) {
            while ($number >= $value) {
                $result .= $symbol;
                $number -= $value;
            }
        }

        return $result;
    }

    private function headingLevelFromStyleId(string $styleId): int
    {
        if (preg_match('/(?:heading|titre)\s*([1-6])/i', $styleId, $match)) {
            return (int) $match[1];
        }

        return 0;
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function numberingMap(?string $xml): array
    {
        $map = [];
        if ($xml === null || $xml === '') {
            return $map;
        }

        $dom = $this->loadDom($xml);
        $xpath = $this->xpath($dom);
        $abstract = [];

        foreach ($xpath->query('//w:abstractNum') as $abs) {
            if (! $abs instanceof DOMElement) {
                continue;
            }
            $id = (int) $abs->getAttribute('w:abstractNumId');
            foreach ($xpath->query('./w:lvl', $abs) as $lvl) {
                if (! $lvl instanceof DOMElement) {
                    continue;
                }
                $ilvl = (int) $lvl->getAttribute('w:ilvl');
                $fmt = $xpath->query('./w:numFmt', $lvl)->item(0);
                $val = $fmt instanceof DOMElement ? strtolower($fmt->getAttribute('w:val')) : 'bullet';
                $abstract[$id][$ilvl] = $val;
            }
        }

        foreach ($xpath->query('//w:num') as $num) {
            if (! $num instanceof DOMElement) {
                continue;
            }
            $numId = (int) $num->getAttribute('w:numId');
            $absNode = $xpath->query('./w:abstractNumId', $num)->item(0);
            $absId = $absNode instanceof DOMElement ? (int) $absNode->getAttribute('w:val') : null;
            if ($absId !== null && isset($abstract[$absId])) {
                $map[$numId] = $abstract[$absId];
            }
        }

        return $map;
    }

    /**
     * @return array<string, array{type: string, target: string}>
     */
    private function relationshipMap(?string $xml): array
    {
        $map = [];
        if ($xml === null || $xml === '') {
            return $map;
        }

        $dom = $this->loadDom($xml);
        foreach ($dom->getElementsByTagName('Relationship') as $rel) {
            if (! $rel instanceof DOMElement) {
                continue;
            }
            $id = $rel->getAttribute('Id');
            $type = $rel->getAttribute('Type');
            $kind = str_contains($type, '/image') ? 'image' : (str_contains($type, '/hyperlink') ? 'hyperlink' : 'other');
            $map[$id] = [
                'type' => $kind,
                'target' => $rel->getAttribute('Target'),
                'external' => strtolower($rel->getAttribute('TargetMode')) === 'external',
            ];
        }

        return $map;
    }

    /**
     * @param  array<string, array{type: string, target: string}>  $rels
     * @return array<string, array{name: string, bytes: string, mime: string}>
     */
    private function extractMedia(ZipArchive $zip, array $rels): array
    {
        $media = [];

        foreach ($rels as $id => $rel) {
            if ($rel['type'] !== 'image' || ($rel['external'] ?? false)) {
                continue;
            }

            $target = str_replace('\\', '/', $rel['target']);
            $bytes = false;
            foreach (['word/'.ltrim($target, '/'), ltrim($target, '/'), 'word/media/'.basename($target)] as $path) {
                $found = $zip->getFromName($path);
                if (is_string($found) && $found !== '') {
                    $bytes = $found;
                    break;
                }
            }

            if (! is_string($bytes) || $bytes === '') {
                continue;
            }

            $name = basename($target);
            $media[$id] = [
                'name' => $name,
                'bytes' => $bytes,
                'mime' => $this->mimeFromName($name),
            ];
        }

        return $media;
    }

    private function mimeFromName(string $name): string
    {
        return match (strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            'bmp' => 'image/bmp',
            default => 'application/octet-stream',
        };
    }

    private function loadDom(string $xml): DOMDocument
    {
        $dom = new DOMDocument;
        $dom->preserveWhiteSpace = false;
        @$dom->loadXML($xml);

        return $dom;
    }

    private function xpath(DOMDocument $dom): DOMXPath
    {
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::WORD_NS);

        return $xpath;
    }
}
