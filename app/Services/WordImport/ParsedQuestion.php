<?php

namespace App\Services\WordImport;

use App\Enums\QuestionType;

class ParsedQuestion
{
    /**
     * @param  list<array{label: string, is_correct: bool}>  $choices
     * @param  list<string>  $accepted
     */
    public function __construct(
        public string $prompt,
        public QuestionType $type,
        public array $choices = [],
        public array $accepted = [],
        /** Illustration de la question : « media://rIdN » à l'analyse, puis adresse de l'image. */
        public ?string $image = null,
        /** Barème de la question (1 par défaut ; les imports CSV / Excel / JSON peuvent le préciser). */
        public int $points = 1,
    ) {}
}
