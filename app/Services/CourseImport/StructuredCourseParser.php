<?php

namespace App\Services\CourseImport;

use App\Enums\QuestionType;
use App\Services\WordImport\ParsedChapter;
use App\Services\WordImport\ParsedCourseDocument;
use App\Services\WordImport\ParsedQuestion;
use App\Support\HtmlSanitizer;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;

/**
 * Transforme un fichier structuré (CSV / texte délimité, Excel .xlsx, JSON) ou un PDF en ParsedCourseDocument,
 * la même structure que l'import Word : l'enregistrement en base est donc commun aux deux.
 *
 * Tableur : une ligne par question (ou une ligne sans question pour ajouter du contenu au chapitre).
 *   chapitre | contenu | question | type | choix | reponse | points
 *
 * Les lignes invalides sont ignorées et listées dans le rapport ; les autres sont importées.
 */
class StructuredCourseParser
{
    public const MAX_ROWS = 5000;

    public const MAX_CHAPTERS = 300;

    /** Nombre maximal de remarques conservées dans le rapport (le reste est résumé). */
    private const MAX_REPORT_LINES = 200;

    /** Colonnes reconnues → variantes acceptées dans l'en-tête (minuscules, sans accents). */
    private const COLUMNS = [
        'chapter' => ['chapitre', 'chapter', 'module', 'lecon', 'titre_chapitre'],
        'content' => ['contenu', 'content', 'contenu_chapitre', 'texte'],
        'question' => ['question', 'enonce', 'prompt', 'intitule'],
        'type' => ['type', 'type_question'],
        'choices' => ['choix', 'choices', 'propositions', 'options'],
        'answer' => ['reponse', 'reponses', 'answer', 'answers', 'bonne_reponse', 'bonnes_reponses', 'corrige'],
        'points' => ['points', 'bareme', 'score'],
    ];

    /** @var list<string> */
    private array $report = [];

    private int $rejected = 0;

    public function __construct(
        private readonly XlsxSheetReader $xlsx,
        private readonly HtmlSanitizer $sanitizer,
        private readonly PdfCourseParser $pdf,
    ) {}

    /**
     * @return array{document: ParsedCourseDocument, report: list<string>, rejected: int}
     */
    public function parse(string $path, string $format, string $fallbackTitle): array
    {
        $this->report = [];
        $this->rejected = 0;

        $document = match ($format) {
            'csv', 'txt' => $this->fromRows($this->readDelimited($path), $fallbackTitle),
            'xlsx' => $this->fromRows($this->xlsx->rows($path), $fallbackTitle),
            'json' => $this->fromJson($path, $fallbackTitle),
            'pdf' => $this->fromPdf($path, $fallbackTitle),
            default => throw new InvalidArgumentException('Format de fichier non pris en charge.'),
        };

        $document->chapters = array_values(array_filter(
            $document->chapters,
            fn (ParsedChapter $chapter): bool => $chapter->title !== '',
        ));

        if ($document->chapters === []) {
            throw new InvalidArgumentException('Aucun chapitre valide n’a été trouvé dans le fichier.'
                .($this->report !== [] ? ' Première erreur : '.$this->report[0] : ''));
        }

        $report = $this->report;
        if ($this->rejected > self::MAX_REPORT_LINES) {
            $report[] = '… et '.($this->rejected - self::MAX_REPORT_LINES).' autre(s) ligne(s) ignorée(s).';
        }

        return ['document' => $document, 'report' => $report, 'rejected' => $this->rejected];
    }

    // ---------------------------------------------------------------- Tableur (CSV, TXT, XLSX)

    /**
     * @param  list<list<string>>  $rows
     */
    private function fromRows(array $rows, string $fallbackTitle): ParsedCourseDocument
    {
        // Ignore les lignes vides avant l'en-tête.
        while ($rows !== [] && implode('', array_map('trim', $rows[0])) === '') {
            array_shift($rows);
        }

        if ($rows === []) {
            throw new InvalidArgumentException('Le fichier est vide.');
        }

        $map = $this->headerMap(array_shift($rows));

        if (count($rows) > self::MAX_ROWS) {
            throw new InvalidArgumentException('Le fichier dépasse '.self::MAX_ROWS.' lignes : découpez-le en plusieurs imports.');
        }

        /** @var array<string, ParsedChapter> $chapters  titre normalisé → chapitre (l'ordre d'apparition est conservé) */
        $chapters = [];

        foreach ($rows as $i => $row) {
            $line = $i + 2; // +1 pour l'en-tête, +1 car les tableurs comptent à partir de 1
            $get = fn (string $key): string => isset($map[$key]) ? trim((string) ($row[$map[$key]] ?? '')) : '';

            if (implode('', array_map(fn ($v) => trim((string) $v), $row)) === '') {
                continue; // ligne vide : ignorée silencieusement
            }

            $chapterTitle = $this->plain($get('chapter'), 255);
            if ($chapterTitle === '') {
                $this->reject("Ligne {$line} : colonne « chapitre » vide — ligne ignorée.");

                continue;
            }

            $key = Str::lower($chapterTitle);
            if (! isset($chapters[$key])) {
                if (count($chapters) >= self::MAX_CHAPTERS) {
                    $this->reject("Ligne {$line} : plus de ".self::MAX_CHAPTERS.' chapitres — ligne ignorée.');

                    continue;
                }
                $chapters[$key] = new ParsedChapter($chapterTitle, '');
            }
            $chapter = $chapters[$key];

            if (($content = $get('content')) !== '') {
                $chapter->content .= $this->toHtml($content);
            }

            if ($get('question') === '') {
                continue; // ligne de contenu seulement
            }

            $question = $this->buildQuestion(
                "Ligne {$line}",
                $get('question'),
                $get('type'),
                $this->splitList($get('choices')),
                $get('answer'),
                $get('points'),
            );

            if ($question !== null) {
                $chapter->questions[] = $question;
            }
        }

        return new ParsedCourseDocument($fallbackTitle, null, array_values($chapters));
    }

    /**
     * @param  list<string>  $header
     * @return array<string, int> clé logique → index de colonne
     */
    private function headerMap(array $header): array
    {
        $map = [];

        foreach ($header as $index => $label) {
            $normalized = Str::of((string) $label)->lower()->ascii()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->toString();

            foreach (self::COLUMNS as $key => $aliases) {
                if (! isset($map[$key]) && in_array($normalized, $aliases, true)) {
                    $map[$key] = $index;
                }
            }
        }

        if (! isset($map['chapter'])) {
            throw new InvalidArgumentException('Colonne « chapitre » introuvable dans la première ligne. Colonnes attendues : chapitre, contenu, question, type, choix, reponse, points.');
        }

        return $map;
    }

    /**
     * @return list<list<string>>
     */
    private function readDelimited(string $path): array
    {
        $raw = (string) file_get_contents($path);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw; // BOM UTF-8 ajouté par Excel

        // Excel sous Windows enregistre souvent en Windows-1252 : on convertit pour garder les accents.
        if (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }

        $firstLine = strtok($raw, "\r\n") ?: '';
        $delimiter = collect([';', ',', "\t", '|'])
            ->sortByDesc(fn (string $d): int => substr_count($firstLine, $d))
            ->first();

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $raw);
        rewind($stream);

        $rows = [];
        while (($row = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            $rows[] = array_map(fn ($v): string => (string) $v, $row);

            if (count($rows) > self::MAX_ROWS + 1) {
                break; // le message d'erreur est produit par fromRows()
            }
        }
        fclose($stream);

        return $rows;
    }

    // ---------------------------------------------------------------- JSON

    private function fromJson(string $path, string $fallbackTitle): ParsedCourseDocument
    {
        try {
            $data = json_decode((string) file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException('Fichier JSON invalide : '.$e->getMessage());
        }

        if (! is_array($data) || ! is_array($data['chapters'] ?? null)) {
            throw new InvalidArgumentException('Le JSON doit contenir une liste « chapters ».');
        }

        if (count($data['chapters']) > self::MAX_CHAPTERS) {
            throw new InvalidArgumentException('Le fichier dépasse '.self::MAX_CHAPTERS.' chapitres.');
        }

        $chapters = [];
        foreach (array_values($data['chapters']) as $c => $item) {
            $where = 'Chapitre '.($c + 1);
            $title = is_array($item) ? $this->plain((string) ($item['title'] ?? ''), 255) : '';

            if ($title === '') {
                $this->reject("{$where} : titre manquant — chapitre ignoré.");

                continue;
            }

            $chapter = new ParsedChapter($title, is_string($item['content'] ?? null) ? $this->toHtml($item['content']) : '');

            foreach (array_values(is_array($item['questions'] ?? null) ? $item['questions'] : []) as $q => $question) {
                if (! is_array($question)) {
                    $this->reject("{$where}, question ".($q + 1).' : format invalide — ignorée.');

                    continue;
                }

                // Choix : ["A", "B"] avec « answer », ou [{"label": "A", "correct": true}, …].
                $choices = [];
                $answer = $question['answer'] ?? $question['answers'] ?? '';
                foreach (is_array($question['choices'] ?? null) ? $question['choices'] : [] as $index => $choice) {
                    if (is_array($choice)) {
                        $choices[] = (string) ($choice['label'] ?? '');
                        if (! empty($choice['correct'])) {
                            $answer = is_array($answer) ? $answer : [];
                            $answer[] = chr(97 + $index);
                        }
                    } elseif (is_scalar($choice)) {
                        $choices[] = (string) $choice;
                    }
                }

                $parsed = $this->buildQuestion(
                    "{$where}, question ".($q + 1),
                    is_scalar($question['prompt'] ?? null) ? (string) $question['prompt'] : '',
                    is_scalar($question['type'] ?? null) ? (string) $question['type'] : '',
                    $choices,
                    is_array($answer) ? implode('|', array_map('strval', $answer)) : (string) $answer,
                    is_scalar($question['points'] ?? null) ? (string) $question['points'] : '',
                );

                if ($parsed !== null) {
                    $chapter->questions[] = $parsed;
                }
            }

            $chapters[] = $chapter;
        }

        $title = $this->plain(is_string($data['title'] ?? null) ? $data['title'] : '', 255);
        $description = is_string($data['description'] ?? null) && trim($data['description']) !== ''
            ? $this->toHtml($data['description'])
            : null;

        return new ParsedCourseDocument($title !== '' ? $title : $fallbackTitle, $description, $chapters);
    }

    // ---------------------------------------------------------------- PDF

    /**
     * Le PDF ne fournit que du texte : chapitres et contenu, sans questions.
     * Les remarques (sommaire ignoré, découpage retenu…) vont au rapport sans compter comme rejets.
     */
    private function fromPdf(string $path, string $fallbackTitle): ParsedCourseDocument
    {
        ['document' => $document, 'notes' => $notes] = $this->pdf->parse($path, $fallbackTitle);
        array_push($this->report, ...$notes);

        return $document;
    }

    // ---------------------------------------------------------------- Questions (commun)

    /**
     * Valide une question et la convertit ; null (et une ligne au rapport) si elle est inutilisable.
     *
     * @param  list<string>  $choices
     */
    private function buildQuestion(string $where, string $prompt, string $type, array $choices, string $answer, string $points): ?ParsedQuestion
    {
        $prompt = $this->plain($prompt, 5000);
        $choices = array_values(array_filter(array_map(fn (string $c): string => $this->plain($c, 255), $choices), fn (string $c): bool => $c !== ''));
        $answer = trim($answer);
        $type = Str::of($type)->lower()->ascii()->replaceMatches('/[^a-z]/', '')->toString();

        if ($prompt === '') {
            return $this->rejectQuestion("{$where} : énoncé vide — question ignorée.");
        }

        if ($answer === '') {
            return $this->rejectQuestion("{$where} : bonne réponse manquante (colonne « reponse ») — question ignorée.");
        }

        $score = $points === '' ? 1 : filter_var($points, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if ($score === false) {
            return $this->rejectQuestion("{$where} : barème « {$points} » invalide (entier de 1 à 100) — question ignorée.");
        }

        // Vrai / faux : QCM à deux propositions.
        if (in_array($type, ['vf', 'vraifaux', 'truefalse', 'boolean', 'booleen'], true)) {
            $choices = ['Vrai', 'Faux'];
            $answer = in_array(Str::lower(Str::ascii($answer)), ['vrai', 'v', 'true', 'oui', '1', 'a'], true) ? 'a' : 'b';
            $type = 'qcm';
        }

        $isText = in_array($type, ['texte', 'text', 'ouverte', 'libre', 'ecrite'], true) || ($type === '' && $choices === []);

        if ($isText) {
            $accepted = array_values(array_unique(array_filter(array_map(fn (string $a): string => $this->plain($a, 255), $this->splitList($answer)))));

            return $accepted === []
                ? $this->rejectQuestion("{$where} : aucune réponse acceptée — question ignorée.")
                : new ParsedQuestion($prompt, QuestionType::Text, accepted: $accepted, points: (int) $score);
        }

        if (count($choices) < 2) {
            return $this->rejectQuestion("{$where} : un QCM demande au moins 2 propositions (colonne « choix », séparées par | ) — question ignorée.");
        }

        $correct = $this->correctIndexes($answer, $choices);
        if ($correct === null) {
            return $this->rejectQuestion("{$where} : réponse « {$answer} » introuvable parmi les propositions (lettre a, b… ou texte exact) — question ignorée.");
        }

        return new ParsedQuestion(
            $prompt,
            QuestionType::MultipleChoice,
            choices: array_map(fn (string $label, int $i): array => [
                'label' => $label,
                'is_correct' => in_array($i, $correct, true),
            ], $choices, array_keys($choices)),
            points: (int) $score,
        );
    }

    /**
     * « b », « a,c », « 2 » ou le libellé exact d'une proposition → indices des bonnes réponses.
     *
     * @param  list<string>  $choices
     * @return list<int>|null
     */
    private function correctIndexes(string $answer, array $choices): ?array
    {
        $normalizedChoices = array_map(fn (string $c): string => Str::of($c)->lower()->ascii()->squish()->toString(), $choices);
        $indexes = [];

        foreach (preg_split('/\s*[|,;]\s*/', $answer) ?: [] as $token) {
            $token = trim($token);
            if ($token === '') {
                continue;
            }

            $normalized = Str::of($token)->lower()->ascii()->squish()->trim(')')->toString();

            if (preg_match('/^[a-z]$/', $normalized)) {
                $index = ord($normalized) - 97;
            } elseif (ctype_digit($normalized)) {
                $index = (int) $normalized - 1;
            } else {
                $index = array_search($normalized, $normalizedChoices, true);
            }

            if ($index === false || ! isset($choices[$index])) {
                return null;
            }

            $indexes[] = (int) $index;
        }

        return $indexes === [] ? null : array_values(array_unique($indexes));
    }

    // ---------------------------------------------------------------- Utilitaires

    /**
     * @return list<string>
     */
    private function splitList(string $value): array
    {
        return $value === '' ? [] : array_map('trim', explode('|', $value));
    }

    /**
     * Texte brut (énoncés, propositions) : aucune balise HTML conservée, espaces normalisés.
     */
    private function plain(string $value, int $max): string
    {
        return Str::limit(Str::squish(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8')), $max, '');
    }

    /**
     * Contenu de chapitre : HTML assaini par la liste blanche du projet, ou texte brut mis en paragraphes.
     */
    private function toHtml(string $value): string
    {
        $value = trim($value);

        if ($value !== strip_tags($value)) {
            return $this->sanitizer->sanitize($value);
        }

        return collect(preg_split('/\R{2,}/', $value) ?: [])
            ->map(fn (string $p): string => '<p>'.nl2br(e(trim($p)), false).'</p>')
            ->implode('');
    }

    private function reject(string $message): void
    {
        $this->rejected++;

        if (count($this->report) < self::MAX_REPORT_LINES) {
            $this->report[] = $message;
        }
    }

    private function rejectQuestion(string $message): null
    {
        $this->reject($message);

        return null;
    }
}
