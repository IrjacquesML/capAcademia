<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateFinalAssessmentsJob;
use App\Jobs\ImportCourseJob;
use App\Models\Course;
use App\Models\CourseImport;
use App\Models\Faculty;
use App\Models\Option;
use App\Models\Promotion;
use App\Services\FinalAssessmentGenerator;
use App\Services\WordImport\WordCourseImporter;
use App\Services\WordImport\WordCourseTemplateGenerator;
use App\Support\PendingWordImport;
use App\Support\UploadLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;
use Throwable;

class CourseImportController extends Controller
{
    public function create(Request $request): View
    {
        $this->authorize('create', Course::class);

        $faculties = Faculty::query()
            ->visibleToStaff($request->user())
            ->with('options:id,faculty_id,name')
            ->orderBy('name')
            ->get();

        return view('admin.courses.import', [
            'faculties' => $faculties,
            'promotions' => Promotion::query()->orderBy('level')->get(),
            'maxUploadLabel' => UploadLimits::wordImportMaxMegabytesLabel(),
            'optionsJson' => $faculties->mapWithKeys(
                fn (Faculty $faculty) => [
                    $faculty->id => $faculty->options->map(fn (Option $option) => [
                        'id' => $option->id,
                        'name' => $option->name,
                    ])->values(),
                ],
            ),
        ]);
    }

    public function template(WordCourseTemplateGenerator $generator): Response
    {
        $this->authorize('create', Course::class);

        return response($generator->bytes(), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => 'attachment; filename="'.WordCourseTemplateGenerator::FILENAME.'"',
        ]);
    }

    /**
     * Étape 1 : envoi du fichier.
     * - .docx : rien n'est créé, on analyse le document et on affiche l'aperçu du découpage.
     * - .csv / .txt / .xlsx / .json / .pdf : le fichier est mis en file d'attente (ImportCourseJob) et
     *   l'administrateur suit l'avancement sur la page de statut.
     */
    public function store(Request $request, WordCourseImporter $importer): RedirectResponse|JsonResponse
    {
        $this->authorize('create', Course::class);

        $maxKilobytes = UploadLimits::wordImportMaxKilobytes();
        $data = $request->validate([
            'faculty_id' => ['required', 'exists:faculties,id'],
            'option_id' => ['required', 'exists:options,id'],
            'promotion_id' => ['required', 'exists:promotions,id'],
            'document' => ['required', 'file', 'max:'.$maxKilobytes],
            'title' => ['nullable', 'string', 'max:255'],
            'is_published' => ['sometimes', 'boolean'],
        ], [
            'document.max' => 'Le fichier est trop volumineux (maximum '.UploadLimits::wordImportMaxMegabytesLabel().').',
        ]);

        $file = $request->file('document');
        $extension = strtolower($file->getClientOriginalExtension());

        if (in_array($extension, CourseImport::FORMATS, true)) {
            return $this->queueStructuredImport($request, $importer, $file, $extension, $data);
        }

        try {
            if ($extension !== 'docx') {
                throw new InvalidArgumentException('Formats acceptés : Word .docx, PDF, tableur .csv / .xlsx, texte délimité .txt ou .json.');
            }

            $importer->assertCanImport($request->user(), (int) $data['faculty_id'], (int) $data['option_id'], (int) $data['promotion_id']);
            // Vérifie dès maintenant que le document est lisible et contient des chapitres.
            $importer->preview((string) $file->getRealPath(), $file->getClientOriginalName());

            $pending = PendingWordImport::store($request->user(), $file, [
                'faculty_id' => (int) $data['faculty_id'],
                'option_id' => (int) $data['option_id'],
                'promotion_id' => (int) $data['promotion_id'],
                'publish' => $request->boolean('is_published', true),
                'auto_assessments' => $request->boolean('auto_assessments', true),
                'title' => filled($data['title'] ?? null) ? trim(strip_tags((string) $data['title'])) : null,
            ]);
        } catch (InvalidArgumentException $exception) {
            return $this->failure($request, $exception->getMessage(), 422);
        } catch (Throwable $exception) {
            report($exception);

            return $this->failure($request, 'L’analyse du document a échoué. Vérifiez que le fichier est un .docx bien structuré.', 500);
        }

        $url = route('admin.courses.import.preview', $pending->token);

        return $request->expectsJson()
            ? response()->json(['redirect_url' => $url])
            : redirect()->to($url);
    }

    /**
     * Étape 2 : aperçu du découpage (chapitres, interrogations, questions ignorées) avant de créer le cours.
     */
    public function preview(Request $request, string $token, WordCourseImporter $importer): View|RedirectResponse
    {
        $this->authorize('create', Course::class);

        $pending = PendingWordImport::find($token, $request->user());
        if ($pending === null) {
            return redirect()->route('admin.courses.import')->with('error', 'Cet import n’est plus disponible. Renvoyez le fichier Word.');
        }

        try {
            $document = $importer->preview($pending->path(), $pending->meta['original_name']);
        } catch (InvalidArgumentException $exception) {
            $pending->delete();

            return redirect()->route('admin.courses.import')->with('error', $exception->getMessage());
        }

        return view('admin.courses.import-preview', [
            'token' => $pending->token,
            'meta' => $pending->meta,
            'document' => $document,
            'faculty' => Faculty::query()->find($pending->meta['faculty_id']),
            'option' => Option::query()->find($pending->meta['option_id']),
            'promotion' => Promotion::query()->find($pending->meta['promotion_id']),
        ]);
    }

    /**
     * Étape 3 : création du cours à partir du fichier analysé.
     */
    public function confirm(Request $request, string $token, WordCourseImporter $importer, FinalAssessmentGenerator $generator): RedirectResponse
    {
        $this->authorize('create', Course::class);

        $pending = PendingWordImport::find($token, $request->user());
        if ($pending === null) {
            return redirect()->route('admin.courses.import')->with('error', 'Cet import n’est plus disponible. Renvoyez le fichier Word.');
        }

        $data = $request->validate(['title' => ['nullable', 'string', 'max:255']]);

        try {
            $course = $importer->importPath(
                actor: $request->user(),
                path: $pending->path(),
                originalName: $pending->meta['original_name'],
                facultyId: (int) $pending->meta['faculty_id'],
                optionId: (int) $pending->meta['option_id'],
                promotionId: (int) $pending->meta['promotion_id'],
                publish: (bool) $pending->meta['publish'],
                title: $data['title'] ?? null,
            );
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'L’import a échoué. Vérifiez que le fichier est un .docx bien structuré.');
        }

        $auto = (bool) ($pending->meta['auto_assessments'] ?? true);
        $pending->delete();

        $questions = $course->chapters->sum(fn ($chapter) => $chapter->quiz?->questions->count() ?? 0);
        $queued = $auto && GenerateFinalAssessmentsJob::queueFor($course, $generator);

        return redirect()
            ->route('admin.courses.show', $course)
            ->with('status', 'Cours importé : '.$course->chapters->where('is_final', false)->count().' chapitre(s), '.$questions.' question(s). '
                .($queued
                    ? 'L’interrogation générale et l’examen final sont en cours de création automatique à partir du cours.'
                    : 'Une interrogation générale et un examen final ont été ajoutés à la fin du cours.'));
    }

    public function cancel(Request $request, string $token): RedirectResponse
    {
        $this->authorize('create', Course::class);

        PendingWordImport::find($token, $request->user())?->delete();

        return redirect()->route('admin.courses.import')->with('status', 'Import annulé : aucun cours n’a été créé.');
    }

    /**
     * Suivi d'un import asynchrone : JSON pour le sondage du front, page HTML sinon.
     */
    public function status(Request $request, CourseImport $courseImport): View|JsonResponse
    {
        $this->authorize('create', Course::class);
        abort_unless($courseImport->isVisibleTo($request->user()), 404);

        if ($request->expectsJson()) {
            return response()->json($courseImport->toStatusPayload());
        }

        return view('admin.courses.import-status', ['import' => $courseImport]);
    }

    /**
     * Modèle CSV (séparateur « ; », encodage UTF-8 avec BOM pour qu'Excel affiche les accents).
     */
    public function csvTemplate(): Response
    {
        $this->authorize('create', Course::class);

        $rows = [
            ['chapitre', 'contenu', 'question', 'type', 'choix', 'reponse', 'points'],
            ['Chapitre 1 — Introduction', 'Texte du chapitre. Une ligne vide sépare deux paragraphes.', '', '', '', '', ''],
            ['Chapitre 1 — Introduction', '', 'Quelle est la capitale du Bénin ?', 'qcm', 'Cotonou | Porto-Novo | Parakou', 'b', '1'],
            ['Chapitre 1 — Introduction', '', 'Quels nombres sont pairs ?', 'qcm', '2 | 3 | 4 | 5', 'a,c', '2'],
            ['Chapitre 1 — Introduction', '', 'La Terre tourne autour du Soleil.', 'vrai_faux', '', 'vrai', '1'],
            ['Chapitre 2 — Suite', 'Contenu du chapitre 2.', 'Combien font 2 + 2 ?', 'texte', '', '4 | quatre', '1'],
        ];

        $stream = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($stream, $row, ';', '"', '');
        }
        rewind($stream);
        $csv = "\xEF\xBB\xBF".stream_get_contents($stream);
        fclose($stream);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="modele-import-cours.csv"',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function queueStructuredImport(Request $request, WordCourseImporter $importer, UploadedFile $file, string $extension, array $data): RedirectResponse|JsonResponse
    {
        try {
            $this->assertFileMatchesExtension($file, $extension);
            $importer->assertCanImport($request->user(), (int) $data['faculty_id'], (int) $data['option_id'], (int) $data['promotion_id']);
        } catch (InvalidArgumentException $exception) {
            return $this->failure($request, $exception->getMessage(), 422);
        }

        // Stocké hors du dossier public, sous un nom aléatoire : le nom d'origine n'est jamais utilisé comme chemin.
        $storedPath = Storage::disk('local')->putFileAs('course-imports', $file, Str::uuid().'.'.$extension);

        $import = CourseImport::query()->create([
            'user_id' => $request->user()->id,
            'faculty_id' => (int) $data['faculty_id'],
            'option_id' => (int) $data['option_id'],
            'promotion_id' => (int) $data['promotion_id'],
            'format' => $extension,
            'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
            'stored_path' => $storedPath,
            'title' => filled($data['title'] ?? null) ? trim(strip_tags((string) $data['title'])) : null,
            'publish' => $request->boolean('is_published', true),
            'auto_assessments' => $request->boolean('auto_assessments', true),
            'status' => CourseImport::PENDING,
        ]);

        // Traité par le worker (php artisan queue:work) ; la page de statut affiche l’avancement.
        ImportCourseJob::dispatch($import->id);

        $url = route('admin.courses.import.status', $import);

        return $request->expectsJson()
            ? response()->json(['redirect_url' => $url, 'status_url' => $url, 'import' => $import->fresh()->toStatusPayload()], 202)
            : redirect()->to($url);
    }

    /**
     * Le contenu doit correspondre à l'extension annoncée (on ne se fie pas au type MIME envoyé par le navigateur).
     */
    private function assertFileMatchesExtension(UploadedFile $file, string $extension): void
    {
        $head = (string) file_get_contents((string) $file->getRealPath(), false, null, 0, 4096);

        if ($extension === 'pdf') {
            // La signature %PDF- doit figurer dans le premier kilo-octet (norme PDF).
            if (! str_contains(substr($head, 0, 1024), '%PDF-')) {
                throw new InvalidArgumentException('Ce fichier n’est pas un PDF valide.');
            }

            return;
        }

        if ($extension === 'xlsx') {
            if (! str_starts_with($head, "PK\x03\x04")) {
                throw new InvalidArgumentException('Ce fichier n’est pas un classeur Excel .xlsx valide (les anciens .xls ne sont pas pris en charge : enregistrez-le en .xlsx).');
            }

            return;
        }

        // CSV, TXT, JSON : texte uniquement — un octet nul trahit un fichier binaire renommé.
        if ($head === '' || str_contains($head, "\0")) {
            throw new InvalidArgumentException('Le fichier est vide ou n’est pas un fichier texte.');
        }

        if ($extension === 'json' && ! in_array(ltrim(preg_replace('/^\xEF\xBB\xBF/', '', $head) ?? $head)[0] ?? '', ['{', '['], true)) {
            throw new InvalidArgumentException('Le fichier .json ne commence pas par un objet JSON.');
        }
    }

    private function failure(Request $request, string $message, int $status): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], $status);
        }

        return back()->withInput()->with('error', $message);
    }
}
