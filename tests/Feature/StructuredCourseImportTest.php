<?php

namespace Tests\Feature;

use App\Enums\QuestionType;
use App\Jobs\ImportCourseJob;
use App\Models\Course;
use App\Models\CourseImport;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesAcademicWorld;
use Tests\TestCase;
use ZipArchive;

class StructuredCourseImportTest extends TestCase
{
    use CreatesAcademicWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_a_csv_is_imported_in_the_background_with_a_line_by_line_report(): void
    {
        $world = $this->createAcademicWorld();
        $super = User::factory()->superAdmin()->create();

        $csv = implode("\n", [
            'Chapitre;Contenu;Question;Type;Choix;Réponse;Points',
            'Les bases;Premier paragraphe <script>alert(1)</script>;;;;;',
            'Les bases;;Capitale du Bénin ?;qcm;Cotonou | Porto-Novo | Parakou;b;2',
            'Les bases;;Nombres pairs ?;qcm;2 | 3 | 4;a,c;',
            'Les bases;;La Terre est ronde.;vrai_faux;;vrai;',
            'Suite;Texte 2;2 + 2 ?;texte;;4 | quatre;',
            'Suite;;Sans réponse ?;qcm;A | B;;',          // rejetée : pas de bonne réponse
            ';;Question orpheline ?;texte;;x;',            // rejetée : pas de chapitre
            'Suite;;Réponse hors liste ?;qcm;A | B;d;',    // rejetée : lettre inexistante
        ]);

        $response = $this->actingAs($super)
            ->postJson(route('admin.courses.import.store'), $this->payload($world, UploadedFile::fake()->createWithContent('banque.csv', $csv), ['title' => 'Cours CSV']))
            ->assertStatus(202);

        $import = CourseImport::query()->sole();
        $this->assertSame(route('admin.courses.import.status', $import), $response->json('status_url'));

        // QUEUE_CONNECTION=sync en test : le job a déjà tourné.
        $status = $this->actingAs($super)->getJson($response->json('status_url'))->assertOk()->json();
        $this->assertSame('completed', $status['status']);
        $this->assertSame(2, $status['chapters']);
        $this->assertSame(4, $status['questions']);
        $this->assertSame(3, $status['rows_rejected']);
        $this->assertStringContainsString('Ligne 7', $status['report'][0]);
        $this->assertStringContainsString('Ligne 8', $status['report'][1]);

        $course = Course::query()->where('title', 'Cours CSV')->sole();
        $this->assertSame(['Les bases', 'Suite'], $course->chapters()->where('is_final', false)->orderBy('position')->pluck('title')->all());
        $this->assertTrue($course->isDocument()); // lu d'un seul tenant, tel que présenté dans le fichier
        $this->assertStringNotContainsString('<script', $course->chapters()->first()->content);

        $capital = Question::query()->where('prompt', 'Capitale du Bénin ?')->with('answers')->sole();
        $this->assertSame(2, $capital->points);
        $this->assertSame(['Porto-Novo'], $capital->answers->where('is_correct', true)->pluck('label')->values()->all());

        $even = Question::query()->where('prompt', 'Nombres pairs ?')->with('answers')->sole();
        $this->assertSame(['2', '4'], $even->answers->where('is_correct', true)->pluck('label')->values()->all());

        $text = Question::query()->where('prompt', '2 + 2 ?')->with('answers')->sole();
        $this->assertSame(QuestionType::Text, $text->type);
        $this->assertSame(['4', 'quatre'], $text->answers->pluck('label')->all());

        // Le fichier envoyé est supprimé après traitement.
        $this->assertNull($import->fresh()->stored_path);
        $this->assertSame([], Storage::disk('local')->allFiles('course-imports'));

        $this->actingAs($super)->get($response->json('status_url'))
            ->assertOk()
            ->assertSee('Cours importé : 2 chapitre(s), 4 question(s).')
            ->assertSee('Ligne 7');
    }

    public function test_an_xlsx_workbook_is_imported(): void
    {
        $world = $this->createAcademicWorld();
        $super = User::factory()->superAdmin()->create();
        $path = $this->makeXlsx([
            ['chapitre', 'question', 'choix', 'reponse'],
            ['Chapitre Excel', 'Couleur du ciel ?', 'Bleu | Vert', 'Bleu'],
            ['Chapitre Excel', 'Racine de 9 ?', '', '3'],
        ]);

        try {
            $this->actingAs($super)
                ->postJson(route('admin.courses.import.store'), $this->payload($world, new UploadedFile($path, 'cours.xlsx', null, null, true)))
                ->assertStatus(202);
        } finally {
            @unlink($path);
        }

        $import = CourseImport::query()->sole();
        $this->assertSame(CourseImport::COMPLETED, $import->status, (string) $import->error);
        $this->assertSame('cours', $import->course->title);
        $this->assertSame(2, $import->questions_count);
        $this->assertSame(QuestionType::Text, Question::query()->where('prompt', 'Racine de 9 ?')->sole()->type);
    }

    public function test_a_json_course_is_imported(): void
    {
        $world = $this->createAcademicWorld();
        $super = User::factory()->superAdmin()->create();
        $json = json_encode([
            'title' => 'Cours JSON',
            'description' => 'Une description.',
            'chapters' => [[
                'title' => 'Intro',
                'content' => '<p>Bonjour <img src=x onerror=alert(1)></p>',
                'questions' => [
                    ['prompt' => 'Q1 ?', 'choices' => [['label' => 'Oui', 'correct' => true], ['label' => 'Non']]],
                    ['prompt' => 'Q2 ?', 'type' => 'texte', 'answer' => ['ok', 'OK !'], 'points' => 3],
                ],
            ]],
        ]);

        $this->actingAs($super)
            ->postJson(route('admin.courses.import.store'), $this->payload($world, UploadedFile::fake()->createWithContent('cours.json', $json)))
            ->assertStatus(202);

        $course = Course::query()->where('title', 'Cours JSON')->sole();
        $this->assertStringNotContainsString('onerror', $course->chapters()->where('is_final', false)->sole()->content);
        $this->assertSame(3, Question::query()->where('prompt', 'Q2 ?')->sole()->points);
        $this->assertSame(CourseImport::COMPLETED, CourseImport::query()->sole()->status);
    }

    public function test_a_file_without_any_valid_chapter_fails_without_creating_a_course(): void
    {
        $world = $this->createAcademicWorld();
        $super = User::factory()->superAdmin()->create();

        $this->actingAs($super)
            ->postJson(route('admin.courses.import.store'), $this->payload($world, UploadedFile::fake()->createWithContent('vide.csv', "question;reponse\nQ ?;a\n")))
            ->assertStatus(202);

        $import = CourseImport::query()->sole();
        $this->assertSame(CourseImport::FAILED, $import->status);
        $this->assertStringContainsString('chapitre', $import->error);
        $this->assertSame(0, Course::query()->where('title', 'vide')->count());
    }

    public function test_disguised_or_unsupported_files_are_rejected_before_queueing(): void
    {
        Queue::fake();
        $world = $this->createAcademicWorld();
        $super = User::factory()->superAdmin()->create();

        // Binaire renommé en .csv.
        $this->actingAs($super)
            ->postJson(route('admin.courses.import.store'), $this->payload($world, UploadedFile::fake()->createWithContent('faux.csv', "\x00\x01binaire")))
            ->assertStatus(422);

        // Texte renommé en .xlsx.
        $this->actingAs($super)
            ->postJson(route('admin.courses.import.store'), $this->payload($world, UploadedFile::fake()->createWithContent('faux.xlsx', 'chapitre;question')))
            ->assertStatus(422);

        // Texte renommé en .pdf.
        $this->actingAs($super)
            ->postJson(route('admin.courses.import.store'), $this->payload($world, UploadedFile::fake()->createWithContent('cours.pdf', 'Chapitre 1')))
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'Ce fichier n’est pas un PDF valide.']);

        // Format inconnu.
        $this->actingAs($super)
            ->postJson(route('admin.courses.import.store'), $this->payload($world, UploadedFile::fake()->createWithContent('cours.odt', 'texte')))
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'Formats acceptés : Word .docx, PDF, tableur .csv / .xlsx, texte délimité .txt ou .json.']);

        Queue::assertNothingPushed();
        $this->assertSame(0, CourseImport::query()->count());
    }

    public function test_a_pdf_course_is_split_into_parts_and_chapters_from_its_numbered_headings(): void
    {
        $world = $this->createAcademicWorld();
        $super = User::factory()->superAdmin()->create();
        $header = 'Les réseaux de test';
        $intro = 'Ce cours présente les bases des réseaux informatiques pour les grands débutants.';

        $pdf = $this->makePdf([
            // Sommaire : ignoré.
            ['Table des matières', 'I.1. Premier chapitre . . . . . . . . . . 2', 'I.2. Second chapitre . . . . . . . . . . 3', 'II.1. Troisième chapitre . . . . . . . . . 4'],
            [$header, $intro, $intro, $intro, $intro],
            // Page de partie : titre sur deux lignes.
            [$header, 'Première partie Les', 'bases du réseau'],
            [$header, 'Introduction', 'Cette partie présente les bases.', 'I.1. Premier chapitre : les', 'réseaux locaux',
                'I.1.1. Définition', 'Un réseau local relie des machines proches.', 'I.1.1.1. Exemple', 'Une salle de classe.', '?', '2'],
            [$header, 'I.2. Second chapitre', 'Texte avec <script>alert(1)</script> dedans.', 'Le débit atteint', '1.5 Mbit/s en moyenne.',
                'Conclusion', 'Fin du chapitre deux.', 'Conclusion', 'Fin de la première partie.', '3'],
            // Partie dont le titre est seul sur la ligne suivante.
            [$header, 'Deuxième partie', 'Aller plus loin', 'II.1. Troisième chapitre', 'Contenu final.', '4'],
        ]);

        $response = $this->actingAs($super)
            ->postJson(route('admin.courses.import.store'), $this->payload($world, UploadedFile::fake()->createWithContent('les-reseaux.pdf', $pdf)))
            ->assertStatus(202);

        $status = $this->actingAs($super)->getJson($response->json('status_url'))->assertOk()->json();
        $this->assertSame('completed', $status['status'], (string) ($status['error'] ?? ''));
        $this->assertSame(0, $status['questions']);
        $this->assertSame(0, $status['rows_rejected']);

        $course = Course::query()->with(['chapters.section', 'sections'])->findOrFail(CourseImport::query()->sole()->course_id);
        $this->assertSame('Les reseaux', $course->title);

        // Les parties ne sont PAS des chapitres : elles regroupent les chapitres.
        $this->assertSame(['I. Les bases du réseau', 'II. Aller plus loin'], $course->sections->pluck('title')->all());
        $chapters = $course->chapters->where('is_final', false)->sortBy('position')->values();
        $this->assertSame([
            'Introduction',                               // avant-propos, hors partie
            'I.1. Premier chapitre : les réseaux locaux', // titre sur deux lignes recollé
            'I.2. Second chapitre',                       // « 1.5 Mbit/s » n'est pas pris pour un titre
            'II.1. Troisième chapitre',
        ], $chapters->pluck('title')->all());
        $this->assertSame([null, 'I. Les bases du réseau', 'I. Les bases du réseau', 'II. Aller plus loin'], $chapters->map(fn ($c) => $c->section?->title)->all());

        // Introduction et conclusion de partie à leur place, pas dans un chapitre.
        $first = $course->sections->first();
        $this->assertStringContainsString('Cette partie présente les bases.', (string) $first->introduction);
        $this->assertStringContainsString('Fin de la première partie.', (string) $first->conclusion);
        $this->assertStringContainsString('Fin du chapitre deux.', $chapters[2]->content);
        $this->assertStringNotContainsString('Fin de la première partie.', $chapters[2]->content);

        // Chaque niveau de titre garde le sien.
        $this->assertStringContainsString('<h3>I.1.1. Définition</h3>', $chapters[1]->content);
        $this->assertStringContainsString('<h4>I.1.1.1. Exemple</h4>', $chapters[1]->content);
        $this->assertStringContainsString('<p>1.5 Mbit/s en moyenne.</p>', $chapters[2]->content);
        $this->assertStringNotContainsString('<script', $chapters[2]->content);

        foreach ($chapters as $chapter) {
            $this->assertStringNotContainsString($header, $chapter->content);             // en-tête de page retiré
            $this->assertStringNotContainsString('Table des matières', $chapter->content); // sommaire retiré
            $this->assertStringNotContainsString('<p>?</p>', $chapter->content);         // pictogramme retiré
        }

        $report = CourseImport::query()->sole()->report;
        $this->assertContains('PDF : 1 page(s) de sommaire ignorée(s).', $report);
        $this->assertContains('PDF : 2 partie(s) et 3 chapitre(s) détecté(s) d’après les titres numérotés (I.1., I.2.…).', $report);
        $this->assertFalse($course->chapters()->whereHas('quiz')->exists()); // aucune interrogation créée
    }

    public function test_a_pdf_with_theme_labels_is_split_by_theme_not_by_its_numbered_subpoints(): void
    {
        $world = $this->createAcademicWorld();
        $super = User::factory()->superAdmin()->create();
        $long = 'Une ligne de texte ordinaire qui occupe presque toute la largeur utile de la page du cours.';

        $pdf = $this->makePdf([
            ['Cours d’Entreprenariat', 'Thème 1 : L’entreprise', '1. Définition', $long, $long,
                '2. Les finalités de l’entreprise', '2.1. La notion de finalité', $long, '2.2. Les types de finalités', $long],
            ['Thème 2 : L’étude financière', '1. Le compte de produits et charges', $long,
                // Lignes de tableau numérotées : pas des intertitres.
                '1. Produits d’exploitation', '2. Charges d’exploitation', '3. Résultat d’exploitation',
                '2. Le plan de trésorerie', $long, 'F.D.R = Ressources stables – immobilisations', $long],
            // Puces dessinées avec une police de symboles (caractère de contrôle) ou un tiret.
            ['Annexe : Guide des formalités', $long, "\x01 Les banques", "\x01 Les chambres de commerce", '- Les foires et salons'],
        ]);

        $this->actingAs($super)
            ->postJson(route('admin.courses.import.store'), $this->payload($world, UploadedFile::fake()->createWithContent('cours.pdf', $pdf)))
            ->assertStatus(202);

        $course = Course::query()->findOrFail(CourseImport::query()->sole()->course_id);
        $this->assertSame('Cours d’Entreprenariat', $course->title);

        $chapters = $course->chapters()->where('is_final', false)->orderBy('position')->get();
        $this->assertSame(['Thème 1 : L’entreprise', 'Thème 2 : L’étude financière', 'Annexe : Guide des formalités'], $chapters->pluck('title')->all());

        $this->assertStringContainsString('<h3>2. Les finalités de l’entreprise</h3>', $chapters[0]->content);
        $this->assertStringContainsString('<h4>2.1. La notion de finalité</h4>', $chapters[0]->content);
        $this->assertStringContainsString('<h3>2. Le plan de trésorerie</h3>', $chapters[1]->content);
        $this->assertStringNotContainsString('<h3>1. Produits d’exploitation</h3>', $chapters[1]->content);
        $this->assertStringNotContainsString('<h4>F.D.R', $chapters[1]->content);
        $this->assertStringContainsString('<ul><li>Les banques</li><li>Les chambres de commerce</li><li>Les foires et salons</li></ul>', $chapters[2]->content);
        $this->assertContains('PDF : 3 chapitre(s) détecté(s) d’après les intitulés « Thème 1 », « Thème 2 »….', CourseImport::query()->sole()->report);
    }

    public function test_a_pdf_table_of_contents_without_dot_leaders_is_dropped_but_an_index_is_kept(): void
    {
        $world = $this->createAcademicWorld();
        $super = User::factory()->superAdmin()->create();

        $pdf = $this->makePdf([
            ['Sommaire', 'Thème 1 : L’entreprise 2', 'Thème 2 : L’environnement 3', 'Annexe : Formalités 4'],
            ['Thème 1 : L’entreprise', 'Texte du thème 1.'],
            // Sortie de commande avec points de suite (« Adresse IP. . . . : 192… ») : du contenu, pas un sommaire.
            ['Thème 2 : L’environnement', 'Texte du thème 2.', 'Adresse IP. . . . . . . . : 192.168.1.17',
                'Masque de sous-réseau . . . . : 255.255.255.0', 'Passerelle par défaut. . . . : 192.168.1.1', 'Serveurs DNS. . . . . . . . : 192.168.1.1'],
            // Index des abréviations (numéros de page après un point ou une liste) : c'est du contenu.
            ['Annexe : Formalités', 'CNSS Caisse nationale de sécurité sociale. 2', 'IS Impôt sur les sociétés. 3, 4',
                'RC Registre du commerce. 2– 3', 'SARL Société à responsabilité limitée. 4'],
        ]);

        $this->actingAs($super)
            ->postJson(route('admin.courses.import.store'), $this->payload($world, UploadedFile::fake()->createWithContent('cours.pdf', $pdf)))
            ->assertStatus(202);

        $course = Course::query()->findOrFail(CourseImport::query()->sole()->course_id);
        $chapters = $course->chapters()->where('is_final', false)->orderBy('position')->get();

        $this->assertSame(['Thème 1 : L’entreprise', 'Thème 2 : L’environnement', 'Annexe : Formalités'], $chapters->pluck('title')->all());
        $this->assertStringContainsString('Texte du thème 1.', $chapters[0]->content); // les VRAIS chapitres, pas le sommaire
        $this->assertStringContainsString('Impôt sur les sociétés', $chapters[2]->content);
        $this->assertStringContainsString('Masque de sous-réseau', $chapters[1]->content);
        $this->assertContains('PDF : 1 page(s) de sommaire ignorée(s).', CourseImport::query()->sole()->report);
    }

    public function test_a_pdf_without_headings_is_split_by_pages_and_an_unreadable_pdf_fails(): void
    {
        $world = $this->createAcademicWorld();
        $super = User::factory()->superAdmin()->create();

        $this->actingAs($super)
            ->postJson(route('admin.courses.import.store'), $this->payload($world, UploadedFile::fake()->createWithContent('notes.pdf', $this->makePdf([
                ['Des notes sans aucun titre numéroté.', 'Une deuxième ligne de texte.'],
                ['Encore du texte sur la page suivante.'],
            ]))))
            ->assertStatus(202);

        $coursesBefore = Course::query()->count();
        $this->assertSame(['Partie 1 (pages 1 à 2)'], Course::query()->findOrFail(CourseImport::query()->sole()->course_id)->chapters()->where('is_final', false)->pluck('title')->all());

        // Signature PDF correcte mais contenu inexploitable : échec propre, aucun cours de plus.
        $this->actingAs($super)
            ->postJson(route('admin.courses.import.store'), $this->payload($world, UploadedFile::fake()->createWithContent('casse.pdf', "%PDF-1.4\nrien d'autre")))
            ->assertStatus(202);

        $failed = CourseImport::query()->where('original_name', 'casse.pdf')->sole();
        $this->assertSame(CourseImport::FAILED, $failed->status);
        $this->assertNotEmpty($failed->error);
        $this->assertSame($coursesBefore, Course::query()->count());
    }

    public function test_a_faculty_admin_cannot_queue_an_import_into_another_faculty_nor_see_others_imports(): void
    {
        Queue::fake();
        $world = $this->createAcademicWorld();
        $foreign = $this->createAcademicWorld();
        $admin = User::factory()->admin()->create(['faculty_id' => $world['faculty']->id]);
        $super = User::factory()->superAdmin()->create();

        $this->actingAs($admin)
            ->postJson(route('admin.courses.import.store'), $this->payload($foreign, UploadedFile::fake()->createWithContent('c.csv', "chapitre\nA\n")))
            ->assertStatus(422);
        Queue::assertNothingPushed();

        $this->actingAs($super)
            ->postJson(route('admin.courses.import.store'), $this->payload($world, UploadedFile::fake()->createWithContent('c.csv', "chapitre\nA\n")))
            ->assertStatus(202);
        Queue::assertPushed(ImportCourseJob::class);

        $this->actingAs($admin)
            ->getJson(route('admin.courses.import.status', CourseImport::query()->sole()))
            ->assertNotFound();
    }

    public function test_a_job_delivered_twice_creates_a_single_course(): void
    {
        $world = $this->createAcademicWorld();
        $super = User::factory()->superAdmin()->create();

        $this->actingAs($super)
            ->postJson(route('admin.courses.import.store'), $this->payload($world, UploadedFile::fake()->createWithContent('unique.csv', "chapitre\nA\n")))
            ->assertStatus(202);

        ImportCourseJob::dispatchSync(CourseImport::query()->sole()->id);

        $this->assertSame(1, Course::query()->where('title', 'unique')->count());
    }

    public function test_the_csv_template_can_be_downloaded(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('admin.courses.import.csv-template'))
            ->assertOk()
            ->assertDownload('modele-import-cours.csv');
    }

    /**
     * @param  array<string, mixed>  $world
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function payload(array $world, UploadedFile $file, array $extra = []): array
    {
        return [
            'faculty_id' => $world['faculty']->id,
            'option_id' => $world['option']->id,
            'promotion_id' => $world['promotion']->id,
            'is_published' => '1',
            'document' => $file,
        ] + $extra;
    }

    /**
     * Classeur .xlsx minimal (chaînes en ligne, sans sharedStrings sauf pour la première ligne).
     *
     * @param  list<list<string>>  $rows
     */
    /**
     * PDF minimal (texte seul, police Helvetica) : une ligne de texte par élément, une page par tableau.
     *
     * @param  list<list<string>>  $pages
     */
    private function makePdf(array $pages): string
    {
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        ];
        $kids = [];
        $next = 4;

        foreach ($pages as $lines) {
            $stream = '';
            foreach (array_values($lines) as $i => $line) {
                $text = strtr(mb_convert_encoding($line, 'Windows-1252', 'UTF-8'), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
                $stream .= 'BT /F1 11 Tf 50 '.(800 - 16 * $i)." Td ({$text}) Tj ET\n";
            }
            $objects[$next] = '<< /Length '.strlen($stream)." >>\nstream\n{$stream}endstream";
            $objects[$next + 1] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents {$next} 0 R >>";
            $kids[] = ($next + 1).' 0 R';
            $next += 2;
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref
0 {$next}
0000000000 65535 f 
";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size {$next} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
    }

    private function makeXlsx(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);

        $shared = $rows[0];
        $sheetRows = '';
        foreach ($rows as $r => $row) {
            $cells = '';
            foreach ($row as $c => $value) {
                if ($value === '') {
                    continue; // cellule vide absente du XML, comme dans Excel
                }
                $ref = chr(65 + $c).($r + 1);
                $cells .= $r === 0
                    ? '<c r="'.$ref.'" t="s"><v>'.$c.'</v></c>'
                    : '<c r="'.$ref.'" t="inlineStr"><is><t>'.htmlspecialchars($value).'</t></is></c>';
            }
            $sheetRows .= '<row r="'.($r + 1).'">'.$cells.'</row>';
        }

        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Cours" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="worksheet" Target="worksheets/feuille.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .implode('', array_map(fn (string $s): string => '<si><t>'.htmlspecialchars($s).'</t></si>', $shared)).'</sst>');
        $zip->addFromString('xl/worksheets/feuille.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$sheetRows.'</sheetData></worksheet>');
        $zip->close();

        return $path;
    }
}
