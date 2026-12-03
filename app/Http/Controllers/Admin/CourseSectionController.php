<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseSection;
use App\Support\HtmlSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Parties d'un cours : création, modification (titre, introduction, conclusion) et suppression.
 * Supprimer une partie ne supprime aucun chapitre : ses chapitres deviennent « sans partie ».
 */
class CourseSectionController extends Controller
{
    public function __construct(private readonly HtmlSanitizer $sanitizer) {}

    public function store(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('update', $course);

        $data = $request->validate(['title' => ['required', 'string', 'max:255']]);

        CourseSection::query()->create([
            'course_id' => $course->id,
            'title' => trim(strip_tags($data['title'])),
            'position' => ((int) $course->sections()->max('position')) + 1,
        ]);

        return redirect()->route('admin.courses.show', $course)
            ->with('status', 'Partie ajoutée. Rattachez-y des chapitres depuis « Modifier le chapitre ».');
    }

    public function update(Request $request, Course $course, CourseSection $section): RedirectResponse
    {
        $this->authorize('update', $course);
        abort_unless((int) $section->course_id === (int) $course->id, 404);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'introduction' => ['nullable', 'string'],
            'conclusion' => ['nullable', 'string'],
        ]);

        $section->update([
            'title' => trim(strip_tags($data['title'])),
            'introduction' => $this->clean($data['introduction'] ?? null),
            'conclusion' => $this->clean($data['conclusion'] ?? null),
        ]);

        return redirect()->route('admin.courses.show', $course)->with('status', 'Partie mise à jour.');
    }

    public function destroy(Request $request, Course $course, CourseSection $section): RedirectResponse
    {
        $this->authorize('update', $course);
        abort_unless((int) $section->course_id === (int) $course->id, 404);

        $section->delete(); // chapters.section_id → NULL (clé étrangère « nullOnDelete »)

        $course->sections()->get()->each(fn (CourseSection $item, int $index) => $item->update(['position' => $index + 1]));

        return redirect()->route('admin.courses.show', $course)->with('status', 'Partie supprimée. Ses chapitres sont conservés.');
    }

    /**
     * Texte simple ou HTML (assaini par la liste blanche du projet) ; vide → null.
     */
    private function clean(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $html = $this->sanitizer->looksLikeHtml($value)
            ? $this->sanitizer->sanitize($value)
            : collect(preg_split('/\R{2,}/', $value) ?: [])->map(fn (string $p): string => '<p>'.nl2br(e(trim($p)), false).'</p>')->implode('');

        return trim($html) === '' ? null : $html;
    }
}
