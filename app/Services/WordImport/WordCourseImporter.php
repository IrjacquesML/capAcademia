<?php

namespace App\Services\WordImport;

use App\Enums\QuestionType;
use App\Models\Answer;
use App\Models\Chapter;
use App\Models\Course;
use App\Models\CourseSection;
use App\Models\Option;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\User;
use App\Support\FinalAssessments;
use App\Support\HtmlSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class WordCourseImporter
{
    public function __construct(
        private readonly WordCourseDocumentParser $parser,
        private readonly HtmlSanitizer $sanitizer,
    ) {}

    public function import(
        User $actor,
        UploadedFile $file,
        int $facultyId,
        int $optionId,
        int $promotionId,
        bool $publish = true,
    ): Course {
        if (strtolower($file->getClientOriginalExtension()) !== 'docx') {
            throw new InvalidArgumentException('Le fichier doit être au format Word .docx (pas .doc).');
        }

        return $this->importPath(
            $actor,
            (string) $file->getRealPath(),
            $file->getClientOriginalName(),
            $facultyId,
            $optionId,
            $promotionId,
            $publish,
        );
    }

    /**
     * Analyse le document sans rien enregistrer (aperçu du découpage avant import).
     */
    public function preview(string $path, string $originalName): ParsedCourseDocument
    {
        return $this->parser->parseFile($path, pathinfo($originalName, PATHINFO_FILENAME));
    }

    /**
     * Vérifie que l'administrateur peut importer dans cette classe (faculté / option / niveau).
     */
    public function assertCanImport(User $actor, int $facultyId, int $optionId, int $promotionId): void
    {
        if (! $actor->isPrivileged()) {
            throw new InvalidArgumentException('Seuls les administrateurs peuvent importer un cours.');
        }

        $option = Option::query()->findOrFail($optionId);
        if ((int) $option->faculty_id !== $facultyId) {
            throw new InvalidArgumentException('L’option ne correspond pas à la faculté choisie.');
        }

        $course = new Course([
            'faculty_id' => $facultyId,
            'option_id' => $optionId,
            'promotion_id' => $promotionId,
        ]);

        if (! $actor->canAccessCourse($course)) {
            throw new InvalidArgumentException('Vous ne pouvez pas importer un cours hors de votre faculté.');
        }
    }

    public function importPath(
        User $actor,
        string $path,
        string $originalName,
        int $facultyId,
        int $optionId,
        int $promotionId,
        bool $publish = true,
        ?string $title = null,
    ): Course {
        $this->assertCanImport($actor, $facultyId, $optionId, $promotionId);

        $parsed = $this->preview($path, $originalName);
        if (filled($title)) {
            $parsed->title = trim((string) $title);
        }

        return $this->importParsed($actor, $parsed, $facultyId, $optionId, $promotionId, $publish);
    }

    /**
     * Enregistre un document déjà analysé (Word, CSV, Excel ou JSON) en UNE transaction :
     * en cas d'erreur, aucun cours, chapitre ni question n'est laissé à moitié créé.
     */
    public function importParsed(
        User $actor,
        ParsedCourseDocument $parsed,
        int $facultyId,
        int $optionId,
        int $promotionId,
        bool $publish = true,
    ): Course {
        $this->assertCanImport($actor, $facultyId, $optionId, $promotionId);

        return DB::transaction(function () use ($parsed, $facultyId, $optionId, $promotionId, $publish): Course {
            $slug = $this->uniqueSlug($facultyId, $optionId, $promotionId, $parsed->title);

            $course = Course::query()->create([
                'faculty_id' => $facultyId,
                'option_id' => $optionId,
                'promotion_id' => $promotionId,
                'title' => $parsed->title,
                'slug' => $slug,
                'description' => $parsed->description,
                'is_published' => $publish,
                // Un cours importé se lit tel qu'il est présenté dans le fichier, d'un seul tenant.
                'layout' => Course::LAYOUT_DOCUMENT,
            ]);

            $mediaUrls = $this->storeMedia($course, $parsed->media);

            // Parties (« I. Le concept et les bases ») : créées avant les chapitres qui y renvoient.
            $sectionIds = [];
            foreach ($parsed->sections as $index => $parsedSection) {
                $sectionIds[$index] = CourseSection::query()->create([
                    'course_id' => $course->id,
                    'title' => Str::limit($parsedSection->title, 255, ''),
                    'introduction' => $this->sanitizeOptional($parsedSection->introduction),
                    'conclusion' => $this->sanitizeOptional($parsedSection->conclusion),
                    'position' => $index + 1,
                ])->id;
            }

            // Sections « Interrogation générale » et « Examen » du fichier : leurs questions vont aux
            // évaluations de fin de cours, au lieu de former des chapitres ordinaires.
            $finalQuestions = array_fill_keys(array_keys(FinalAssessments::TYPES), []);
            $chapters = [];
            foreach ($parsed->chapters as $parsedChapter) {
                $type = FinalAssessments::typeFromTitle($parsedChapter->title);
                if ($type !== null && trim(strip_tags($parsedChapter->content)) === '') {
                    array_push($finalQuestions[$type], ...$parsedChapter->questions);
                } else {
                    $chapters[] = $parsedChapter;
                }
            }

            foreach ($chapters as $index => $parsedChapter) {
                $this->storeChapter($course, $parsedChapter, $index + 1, $mediaUrls, $sectionIds[$parsedChapter->section] ?? null);
            }

            // Interrogation générale puis examen final, toujours en dernier. Sans question, une évaluation
            // reste non publiée (invisible des étudiants) jusqu'à ce que l'enseignant y ajoute sa banque.
            $position = count($chapters);
            foreach (FinalAssessments::TYPES as $type => $definition) {
                $this->storeChapter(
                    $course,
                    new ParsedChapter($definition['title'], '<p>'.e($definition['intro']).'</p>', $finalQuestions[$type]),
                    ++$position,
                    $mediaUrls,
                    finalType: $type,
                );
            }

            return $course->load('chapters.quiz.questions.answers');
        });
    }

    private function sanitizeOptional(string $html): ?string
    {
        $clean = trim($html) === '' ? '' : trim($this->sanitizer->sanitize($html));

        return $clean === '' ? null : $clean;
    }

    /**
     * @param  array<string, string>  $mediaUrls
     */
    private function storeChapter(Course $course, ParsedChapter $parsedChapter, int $position, array $mediaUrls, ?int $sectionId = null, ?string $finalType = null): void
    {
        $final = $finalType !== null;
        $content = $parsedChapter->content !== ''
            ? $this->sanitizer->sanitize(strtr($parsedChapter->content, $mediaUrls))
            : '<p>Contenu à compléter.</p>';

        $chapter = Chapter::query()->create([
            'course_id' => $course->id,
            'section_id' => $sectionId,
            'title' => $parsedChapter->title,
            'slug' => Str::slug($parsedChapter->title).'-'.$position,
            'content' => $content !== '' ? $content : '<p>Contenu à compléter.</p>',
            'position' => $position,
            'is_published' => ! $final || $parsedChapter->questions !== [],
            'is_final' => $final,
            'final_type' => $finalType,
        ]);

        if ($parsedChapter->questions === []) {
            return;
        }

        $quiz = Quiz::query()->create([
            'chapter_id' => $chapter->id,
            'title' => $final ? FinalAssessments::title($finalType).' — '.$course->title : 'Interrogation — '.$parsedChapter->title,
            'description' => $final ? 'Questions portant sur l’ensemble du cours.' : 'Interrogation générée à partir du fichier importé.',
            'passing_score' => 50,
        ]);

        foreach ($parsedChapter->questions as $qIndex => $parsedQuestion) {
            $image = $parsedQuestion->image !== null ? strtr($parsedQuestion->image, $mediaUrls) : null;

            $question = Question::query()->create([
                'quiz_id' => $quiz->id,
                'type' => $parsedQuestion->type,
                'prompt' => $parsedQuestion->prompt,
                'image_url' => $image !== null && preg_match('#^(/storage/|https?://)#i', $image) ? $image : null,
                'points' => max(1, $parsedQuestion->points),
                'position' => $qIndex + 1,
            ]);

            if ($parsedQuestion->type === QuestionType::Text) {
                foreach ($parsedQuestion->accepted as $aIndex => $label) {
                    Answer::query()->create([
                        'question_id' => $question->id,
                        'label' => $label,
                        'is_correct' => true,
                        'position' => $aIndex + 1,
                    ]);
                }

                continue;
            }

            foreach ($parsedQuestion->choices as $aIndex => $choice) {
                Answer::query()->create([
                    'question_id' => $question->id,
                    'label' => $choice['label'],
                    'is_correct' => $choice['is_correct'],
                    'position' => $aIndex + 1,
                ]);
            }
        }
    }

    private function uniqueSlug(int $facultyId, int $optionId, int $promotionId, string $title): string
    {
        $base = Str::slug($title) ?: 'cours-importe';
        $slug = $base;
        $i = 2;

        while (Course::query()->where([
            'faculty_id' => $facultyId,
            'option_id' => $optionId,
            'promotion_id' => $promotionId,
            'slug' => $slug,
        ])->exists()) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }

    /**
     * @param  array<string, array{name: string, bytes: string, mime: string}>  $media
     * @return array<string, string>
     */
    private function storeMedia(Course $course, array $media): array
    {
        $urls = [];

        foreach ($media as $rId => $file) {
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (! in_array($ext, WordCourseDocumentParser::DISPLAYABLE_IMAGES, true)) {
                continue;
            }

            $name = Str::slug($rId).'-'.Str::lower(Str::random(6)).'.'.$ext;
            $path = 'course-media/'.$course->id.'/'.$name;
            Storage::disk('public')->put($path, $file['bytes']);
            $urls['media://'.$rId] = '/storage/'.$path;
        }

        return $urls;
    }
}
