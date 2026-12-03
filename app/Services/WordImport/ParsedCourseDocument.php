<?php

namespace App\Services\WordImport;

class ParsedCourseDocument
{
    /**
     * @param  list<ParsedChapter>  $chapters
     * @param  array<string, array{name: string, bytes: string, mime: string}>  $media
     */
    public function __construct(
        public string $title,
        public ?string $description,
        public array $chapters,
        public array $media = [],
        /** @var list<string> Remarques générales sur le découpage (structure détectée, etc.) */
        public array $notes = [],
        /** @var list<ParsedSection> Parties du cours (vide = chapitres sans regroupement) */
        public array $sections = [],
    ) {}

    public function questionCount(): int
    {
        return array_sum(array_map(fn (ParsedChapter $chapter): int => count($chapter->questions), $this->chapters));
    }

    /**
     * @return list<string>
     */
    public function allWarnings(): array
    {
        $warnings = [];
        foreach ($this->chapters as $chapter) {
            foreach ($chapter->warnings as $warning) {
                $warnings[] = $chapter->title.' — '.$warning;
            }
        }

        return $warnings;
    }
}
