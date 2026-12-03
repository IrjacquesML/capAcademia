<?php

namespace App\Services\WordImport;

class ParsedChapter
{
    /**
     * @param  list<ParsedQuestion>  $questions
     */
    public function __construct(
        public string $title,
        public string $content,
        public array $questions = [],
        /** @var list<string> Remarques de l'import pour ce chapitre (questions ignorées, etc.) */
        public array $warnings = [],
        /** Indice de la partie dans ParsedCourseDocument::$sections ; null = chapitre hors partie. */
        public ?int $section = null,
    ) {}
}
