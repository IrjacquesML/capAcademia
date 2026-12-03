<?php

namespace App\Services\WordImport;

/**
 * Partie d'un cours analysé (« I. Le concept et les bases »). Les chapitres y renvoient par
 * ParsedChapter::$section (indice dans ParsedCourseDocument::$sections).
 */
class ParsedSection
{
    public function __construct(
        public string $title,
        public string $introduction = '',
        public string $conclusion = '',
    ) {}
}
