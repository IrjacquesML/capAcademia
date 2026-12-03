<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\Course;
use App\Models\Question;
use App\Models\User;
use App\Services\WordImport\WordCourseDocumentParser;
use App\Services\WordImport\WordCourseTemplateGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesAcademicWorld;
use Tests\TestCase;
use ZipArchive;

class WordCourseImportTest extends TestCase
{
    use CreatesAcademicWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Les fichiers Word en attente d'aperçu ne doivent pas atterrir dans le vrai dossier storage.
        Storage::fake('local');
    }

    public function test_a_super_admin_can_import_a_word_course_split_into_chapters_and_quizzes(): void
    {
        $world = $this->createAcademicWorld();
        $super = User::factory()->superAdmin()->create();
        $path = $this->makeDocx();

        try {
            $response = $this->actingAs($super)->post(route('admin.courses.import.store'), [
                'faculty_id' => $world['faculty']->id,
                'option_id' => $world['option']->id,
                'promotion_id' => $world['promotion']->id,
                'is_published' => '1',
                'document' => new UploadedFile(
                    $path,
                    'algorithmique.docx',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    null,
                    true,
                ),
            ]);
        } finally {
            @unlink($path);
        }

        // Étape 1 : rien n'est créé, on est redirigé vers l'aperçu du découpage.
        $this->assertFalse(Course::query()->where('title', 'Algorithmique importée')->exists());
        $preview = $response->headers->get('Location');
        $this->assertStringContainsString('/import/apercu/', (string) $preview);

        $this->actingAs($super)->get($preview)
            ->assertOk()
            ->assertSee('Aperçu de l’import')
            ->assertSee('Les algorithmes')
            ->assertSee('Complexité')
            ->assertSee('Rien n’est encore créé', false);

        // Étape 2 : confirmation.
        $token = basename((string) parse_url((string) $preview, PHP_URL_PATH));
        $this->actingAs($super)->post(route('admin.courses.import.confirm', $token), ['title' => 'Algorithmique importée']);

        $course = Course::query()->where('title', 'Algorithmique importée')->first();
        $this->assertNotNull($course);

        $this->assertSame(2, $course->chapters()->where('is_final', false)->count());
        // Interrogation générale puis examen final, en dernier, invisibles tant qu'ils n'ont pas de questions.
        $finals = $course->chapters()->where('is_final', true)->orderBy('position')->get();
        $this->assertSame(['interrogation' => 3, 'examen' => 4], $finals->pluck('position', 'final_type')->all());
        $this->assertFalse($finals->contains('is_published', true));
        $this->assertSame(2, Question::query()->whereHas('quiz.chapter', fn ($query) => $query->where('course_id', $course->id))->count());
        $this->assertTrue(
            Chapter::query()->where('course_id', $course->id)->where('title', 'Les algorithmes')->exists()
        );
    }

    public function test_a_student_cannot_import_a_word_course(): void
    {
        $world = $this->createAcademicWorld();
        $path = $this->makeDocx();

        try {
            $this->actingAs($world['student'])
                ->post(route('admin.courses.import.store'), [
                    'faculty_id' => $world['faculty']->id,
                    'option_id' => $world['option']->id,
                    'promotion_id' => $world['promotion']->id,
                    'document' => new UploadedFile($path, 'cours.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true),
                ])
                ->assertRedirect(route('dashboard'));
        } finally {
            @unlink($path);
        }
    }

    public function test_ajax_import_redirects_to_the_course_with_a_success_message(): void
    {
        $world = $this->createAcademicWorld();
        $super = User::factory()->superAdmin()->create();
        $path = $this->makeDocx();

        try {
            $response = $this->actingAs($super)->postJson(route('admin.courses.import.store'), [
                'faculty_id' => $world['faculty']->id,
                'option_id' => $world['option']->id,
                'promotion_id' => $world['promotion']->id,
                'is_published' => '1',
                'document' => new UploadedFile(
                    $path,
                    'algorithmique.docx',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    null,
                    true,
                ),
            ]);
        } finally {
            @unlink($path);
        }

        $response->assertOk();
        $previewUrl = (string) $response->json('redirect_url');
        $this->assertStringContainsString('/import/apercu/', $previewUrl);
        $token = basename((string) parse_url($previewUrl, PHP_URL_PATH));

        $confirm = $this->actingAs($super)->post(route('admin.courses.import.confirm', $token));

        $course = Course::query()->where('title', 'Algorithmique importée')->firstOrFail();
        $message = 'Cours importé : 2 chapitre(s), 2 question(s).';
        $confirm->assertRedirect(route('admin.courses.show', $course));

        $this->get(route('admin.courses.show', $course))
            ->assertOk()
            ->assertSee($message);

        // Le fichier temporaire est supprimé après l'import : la même confirmation ne marche plus.
        $this->actingAs($super)->post(route('admin.courses.import.confirm', $token))
            ->assertRedirect(route('admin.courses.import'));
        $this->assertSame(1, Course::query()->where('title', 'Algorithmique importée')->count());
    }

    public function test_a_faculty_admin_cannot_import_into_another_faculty(): void
    {
        $world = $this->createAcademicWorld();
        $admin = User::factory()->admin()->create(['faculty_id' => $world['faculty']->id]);
        $foreign = $this->createAcademicWorld();
        $path = $this->makeDocx();

        try {
            $this->actingAs($admin)
                ->post(route('admin.courses.import.store'), [
                    'faculty_id' => $foreign['faculty']->id,
                    'option_id' => $foreign['option']->id,
                    'promotion_id' => $foreign['promotion']->id,
                    'document' => new UploadedFile($path, 'cours.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true),
                ])
                ->assertRedirect();
        } finally {
            @unlink($path);
        }

        $this->assertFalse(Course::query()->where('title', 'Algorithmique importée')->exists());
    }

    public function test_an_admin_can_download_the_word_course_template(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.courses.import.template'))
            ->assertOk()
            ->assertDownload(WordCourseTemplateGenerator::FILENAME)
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    }

    public function test_the_word_template_can_be_parsed_into_chapters_and_quizzes(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'ca-tpl-').'.docx';
        file_put_contents($path, (new WordCourseTemplateGenerator)->bytes());

        try {
            $parsed = (new WordCourseDocumentParser)->parseFile($path);
        } finally {
            @unlink($path);
        }

        $this->assertSame('Titre du cours (à modifier)', $parsed->title);
        $this->assertCount(2, $parsed->chapters);
        $this->assertSame('Chapitre 1 — titre du chapitre', $parsed->chapters[0]->title);
        $this->assertCount(2, $parsed->chapters[0]->questions);
        $this->assertStringContainsString('<strong>algorithme</strong>', $parsed->chapters[0]->content);
        $this->assertStringContainsString('<table>', $parsed->chapters[0]->content);
        $this->assertStringContainsString('<h6 ', $parsed->chapters[0]->content);
        // Chapitre 2 : (juste), « Réponse : b », Vrai ou faux et corrigé groupé.
        $this->assertCount(4, $parsed->chapters[1]->questions);
        $this->assertSame([], $parsed->chapters[1]->warnings);
    }

    public function test_the_import_form_shows_the_upload_size_limit(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.courses.import'))
            ->assertOk()
            ->assertSee('Taille maximale')
            ->assertSee('data-course-import-form', false)
            ->assertSee('data-upload-progress', false)
            ->assertSee('request.upload.addEventListener', false);
    }

    public function test_a_student_cannot_download_the_word_template(): void
    {
        $world = $this->createAcademicWorld();

        $this->actingAs($world['student'])
            ->get(route('admin.courses.import.template'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_an_oversized_post_shows_a_french_error_page(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)
            ->from(route('admin.courses.import'))
            ->withServerVariables(['CONTENT_LENGTH' => 999_999_999])
            ->post(route('admin.courses.import.store'))
            ->assertStatus(413)
            ->assertSee('trop volumineux', false)
            ->assertDontSee('PostTooLargeException');
    }

    public function test_an_import_can_be_cancelled_and_only_its_owner_can_see_it(): void
    {
        $world = $this->createAcademicWorld();
        $super = User::factory()->superAdmin()->create();
        $other = User::factory()->superAdmin()->create();
        $path = $this->makeDocx();

        try {
            $response = $this->actingAs($super)->post(route('admin.courses.import.store'), [
                'faculty_id' => $world['faculty']->id,
                'option_id' => $world['option']->id,
                'promotion_id' => $world['promotion']->id,
                'document' => new UploadedFile($path, 'cours.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true),
            ]);
        } finally {
            @unlink($path);
        }

        $token = basename((string) parse_url((string) $response->headers->get('Location'), PHP_URL_PATH));

        // Un autre administrateur ne peut ni voir ni confirmer cet import.
        $this->actingAs($other)->get(route('admin.courses.import.preview', $token))->assertRedirect(route('admin.courses.import'));
        $this->actingAs($other)->post(route('admin.courses.import.confirm', $token))->assertRedirect(route('admin.courses.import'));
        $this->assertSame(0, Course::query()->count() - 1); // seul le cours du monde de test existe

        $this->actingAs($super)->delete(route('admin.courses.import.cancel', $token))->assertRedirect(route('admin.courses.import'));
        $this->actingAs($super)->get(route('admin.courses.import.preview', $token))->assertRedirect(route('admin.courses.import'));
    }

    public function test_an_unpublished_import_stays_a_draft(): void
    {
        $world = $this->createAcademicWorld();
        $super = User::factory()->superAdmin()->create();
        $path = $this->makeDocx();

        try {
            $response = $this->actingAs($super)->post(route('admin.courses.import.store'), [
                'faculty_id' => $world['faculty']->id,
                'option_id' => $world['option']->id,
                'promotion_id' => $world['promotion']->id,
                'is_published' => '0', // case « Publier immédiatement » décochée
                'document' => new UploadedFile($path, 'cours.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true),
            ]);
        } finally {
            @unlink($path);
        }

        $preview = (string) $response->headers->get('Location');
        $this->actingAs($super)->get($preview)->assertSee('brouillon');
        $this->actingAs($super)->post(route('admin.courses.import.confirm', basename((string) parse_url($preview, PHP_URL_PATH))));

        $this->assertFalse(Course::query()->where('title', 'Algorithmique importée')->firstOrFail()->is_published);
        $this->get(route('admin.courses.import'))->assertSee('name="is_published" value="0"', false);
    }

    public function test_the_parser_reads_common_teacher_layouts(): void
    {
        $styles = '<?xml version="1.0" encoding="UTF-8"?><w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            .'<w:style w:type="paragraph" w:styleId="Title"><w:name w:val="Title"/></w:style>'
            .'<w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:pPr><w:outlineLvl w:val="0"/></w:pPr></w:style>'
            .'</w:styles>';

        $xml = $this->wrap(
            $this->p('Title', 'Géographie du Congo')
            .$this->p(null, 'Description.')
            .$this->p('Heading1', 'Le relief').$this->p(null, 'Texte du relief.')
            .$this->p(null, 'Exercices :')
            .$this->p(null, 'Question 1 : Quelle est la capitale')
            .$this->p(null, 'du pays ?')
            .$this->p(null, 'a) Lubumbashi').$this->p(null, 'b) Kinshasa')
            .$this->p(null, 'Réponse : b')
            .$this->p(null, '2. Vrai ou faux : le fleuve Congo est le plus profond du monde.')
            .$this->p(null, 'Réponse : Vrai')
            .$this->p(null, '3. Quel fleuve traverse Kinshasa ?')
            .$this->p(null, 'a) Nil').$this->p(null, 'b) Congo')
            .$this->p(null, '4. Question sans bonne réponse ?')
            .$this->p(null, 'a) Oui').$this->p(null, 'b) Non')
            .$this->p(null, 'Corrigé : 3-b')
            .$this->p('Heading1', 'Le climat').$this->p(null, 'Texte du climat.')
        );

        $parsed = (new WordCourseDocumentParser)->parseXml($xml, $styles, 'nom-du-fichier');

        // Le style « Titre » donne le titre du cours ; chaque Titre 1 devient un chapitre (aucun n'est perdu).
        $this->assertSame('Géographie du Congo', $parsed->title);
        $this->assertSame(['Le relief', 'Le climat'], array_map(fn ($c) => $c->title, $parsed->chapters));
        $this->assertStringNotContainsString('Exercices', $parsed->chapters[0]->content);

        $questions = $parsed->chapters[0]->questions;
        $this->assertCount(3, $questions);

        // « Réponse : b » désigne la proposition b, et l'énoncé sur deux lignes est recollé.
        $this->assertSame('Quelle est la capitale du pays ?', $questions[0]->prompt);
        $this->assertSame([false, true], array_column($questions[0]->choices, 'is_correct'));

        // Vrai ou faux → question à deux propositions.
        $this->assertSame(['Vrai', 'Faux'], array_column($questions[1]->choices, 'label'));
        $this->assertSame([true, false], array_column($questions[1]->choices, 'is_correct'));

        // Corrigé groupé en fin d'interrogation.
        $this->assertSame([false, true], array_column($questions[2]->choices, 'is_correct'));

        // La question sans bonne réponse est signalée au lieu d'être perdue en silence.
        $this->assertCount(1, $parsed->chapters[0]->warnings);
        $this->assertStringContainsString('Question 4', $parsed->chapters[0]->warnings[0]);
    }

    public function test_several_heading_1_become_chapters_instead_of_losing_the_first_one(): void
    {
        $xml = $this->wrap(
            $this->p('Heading1', 'Introduction').$this->p(null, 'Texte 1.')
            .$this->p('Heading1', 'Le bilan').$this->p(null, 'Texte 2.')
            .$this->p('Heading1', 'Le compte de résultat').$this->p(null, 'Texte 3.')
        );

        $parsed = (new WordCourseDocumentParser)->parseXml($xml, null, 'Comptabilité');

        $this->assertSame('Comptabilité', $parsed->title);
        $this->assertCount(3, $parsed->chapters);
        $this->assertSame('Introduction', $parsed->chapters[0]->title);
    }

    public function test_images_are_imported_in_chapters_and_questions(): void
    {
        Storage::fake('public');
        $world = $this->createAcademicWorld();
        $super = User::factory()->superAdmin()->create();

        $drawing = fn (string $rid, string $descr = '') => '<w:r><w:drawing><wp:inline><wp:extent cx="1905000" cy="952500"/><wp:docPr id="1" name="Image" descr="'.$descr.'"/>'
            .'<a:graphic><a:graphicData><pic:pic><pic:blipFill><a:blip r:embed="'.$rid.'"/></pic:blipFill></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>';
        $framed = '<w:r><mc:AlternateContent><mc:Choice Requires="wps">'.$drawing('rId2').'</mc:Choice><mc:Fallback/></mc:AlternateContent></w:r>';

        $body = $this->p('Heading1', 'Cours illustré')
            .$this->p('Heading2', 'Les cartes')
            .'<w:p>'.$drawing('rId1', 'Carte du Congo').'</w:p>'
            .'<w:p>'.$framed.'</w:p>'
            .'<w:p>'.$drawing('rId3').'</w:p>'
            .$this->p('Heading3', 'Interrogation')
            .$this->p(null, '1. Que représente cette carte ?')
            .'<w:p>'.$drawing('rId1').'</w:p>'
            .$this->p(null, 'a) Le Congo *')
            .$this->p(null, 'b) Le Kenya');

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document '
            .'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" '
            .'xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" '
            .'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
            .'xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture" '
            .'xmlns:mc="http://schemas.openxmlformats.org/markup-compatibility/2006">'
            .'<w:body>'.$body.'</w:body></w:document>';
        $rels = '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/image1.png"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/image2.jpeg"/>'
            .'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/image3.emf"/>'
            .'</Relationships>';
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');

        $path = tempnam(sys_get_temp_dir(), 'ca-img').'.docx';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', $xml);
        $zip->addFromString('word/_rels/document.xml.rels', $rels);
        $zip->addFromString('word/media/image1.png', $png);
        $zip->addFromString('word/media/image2.jpeg', $png);
        $zip->addFromString('word/media/image3.emf', 'EMF');
        $zip->close();

        try {
            $response = $this->actingAs($super)->post(route('admin.courses.import.store'), [
                'faculty_id' => $world['faculty']->id,
                'option_id' => $world['option']->id,
                'promotion_id' => $world['promotion']->id,
                'document' => new UploadedFile($path, 'illustre.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true),
            ]);
        } finally {
            @unlink($path);
        }

        $preview = (string) $response->headers->get('Location');
        $this->actingAs($super)->get($preview)
            ->assertOk()
            ->assertSee('avec image')
            ->assertSee('format EMF', false);

        $this->actingAs($super)->post(route('admin.courses.import.confirm', basename((string) parse_url($preview, PHP_URL_PATH))));

        $course = Course::query()->where('title', 'Cours illustré')->firstOrFail();
        $chapter = $course->chapters()->with('quiz.questions')->firstOrFail();

        // Image ordinaire (avec texte alternatif et largeur) et image dans un cadre : copiées et affichées.
        $this->assertSame(2, substr_count($chapter->content, 'src="/storage/course-media/'));
        $this->assertStringContainsString('alt="Carte du Congo"', $chapter->content);
        $this->assertStringContainsString('width: 200px', $chapter->content);
        $this->assertStringNotContainsString('media://', $chapter->content);
        // Format EMF : mention visible au lieu d'une image cassée.
        $this->assertStringContainsString('format EMF', $chapter->content);

        // L'image de la question est rattachée à la question et le fichier existe.
        $question = $chapter->quiz->questions->first();
        $this->assertStringStartsWith('/storage/course-media/', (string) $question->image_url);
        Storage::disk('public')->assertExists(substr((string) $question->image_url, strlen('/storage/')));

        // L'étudiant voit l'image de la question.
        $this->actingAs($world['student'])
            ->get(route('chapters.show', [$course, $chapter]))
            ->assertOk()
            ->assertSee($question->image_url, false);

        // Réenregistrer l'interrogation dans l'éditeur conserve l'image.
        $this->actingAs($super)->put(route('admin.quizzes.update', [$course, $chapter]), [
            'title' => 'Interrogation',
            'passing_score' => 50,
            'questions' => [[
                'prompt' => $question->prompt,
                'image_url' => $question->image_url,
                'type' => 'multiple_choice',
                'points' => 1,
                'choices' => ['Le Congo', 'Le Kenya'],
                'correct' => '0',
            ]],
        ])->assertSessionHasNoErrors();
        $this->assertSame($question->image_url, $chapter->quiz()->first()->questions()->first()->image_url);
    }

    private function wrap(string $body): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            .$body.'</w:body></w:document>';
    }

    private function makeDocx(): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            .$this->p('Heading1', 'Algorithmique importée')
            .$this->p(null, 'Description du cours importé.')
            .$this->p('Heading2', 'Les algorithmes')
            .$this->p(null, 'Un algorithme est une suite d’instructions.')
            .$this->p('Heading3', 'Interrogation')
            .$this->p(null, '1. Un algorithme doit-il se terminer ?')
            .$this->p(null, 'a) Oui *')
            .$this->p(null, 'b) Non')
            .$this->p('Heading2', 'Complexité')
            .$this->p(null, 'Le grand O mesure le pire des cas.')
            .$this->p(null, '1. Quelle notation pour le pire cas ?')
            .$this->p(null, 'a) Big O (juste)')
            .$this->p(null, 'b) Aléatoire')
            .'</w:body></w:document>';

        $path = tempnam(sys_get_temp_dir(), 'ca').'.docx';
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('word/document.xml', $xml);
        $zip->close();

        return $path;
    }

    private function p(?string $style, string $text): string
    {
        $styleXml = $style ? '<w:pPr><w:pStyle w:val="'.$style.'"/></w:pPr>' : '';

        return '<w:p>'.$styleXml.'<w:r><w:t>'.htmlspecialchars($text, ENT_XML1).'</w:t></w:r></w:p>';
    }
}
