<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Models\ClassChangeRequest;
use App\Services\AuditLogger;
use App\Support\AcademicChoices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Côté étudiant : demander (ou annuler) un changement de classe depuis son profil.
 */
class ClassChangeRequestController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isStudent(), 403);

        if ($user->classChangeRequests()->where('status', ClassChangeRequest::PENDING)->exists()) {
            return back()->with('error', 'Vous avez déjà une demande en attente. Annulez-la pour en faire une nouvelle.');
        }

        $data = $request->validateWithBag('classChange', [
            'faculty_id' => ['required', 'exists:faculties,id'],
            'option_id' => [
                'required',
                Rule::exists('options', 'id')->where('faculty_id', $request->input('faculty_id')),
            ],
            'promotion_id' => ['required', 'exists:promotions,id'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ], [
            'option_id.exists' => 'Cette option n’appartient pas à la faculté choisie.',
        ]);

        $target = [(int) $data['faculty_id'], (int) $data['option_id'], (int) $data['promotion_id']];

        if ($target === [(int) $user->faculty_id, (int) $user->option_id, (int) $user->promotion_id]) {
            return back()->withInput()->withErrors(['promotion_id' => 'C’est déjà votre classe actuelle.'], 'classChange');
        }

        if (! AcademicChoices::hasPublishedCourse(...$target)) {
            return back()->withInput()->withErrors(
                ['promotion_id' => 'Aucun cours publié ne correspond à cette faculté, cette option et ce niveau.'],
                'classChange',
            );
        }

        $classChange = $user->classChangeRequests()->create([
            'from_faculty_id' => $user->faculty_id,
            'from_option_id' => $user->option_id,
            'from_promotion_id' => $user->promotion_id,
            'faculty_id' => $target[0],
            'option_id' => $target[1],
            'promotion_id' => $target[2],
            'reason' => filled($data['reason'] ?? null) ? trim($data['reason']) : null,
            'status' => ClassChangeRequest::PENDING,
        ]);

        $classChange->load(['faculty', 'option', 'promotion', 'fromFaculty', 'fromOption', 'fromPromotion']);

        $this->audit->record($user, AuditAction::ClassChangeRequested, [
            'class_change_request_id' => $classChange->id,
            'from' => $classChange->fromLabel(),
            'to' => $classChange->targetLabel(),
        ]);

        return back()->with('status', 'Demande envoyée. Vous gardez votre classe actuelle jusqu’à la validation par un administrateur.');
    }

    public function destroy(Request $request, ClassChangeRequest $classChange): RedirectResponse
    {
        abort_unless((int) $classChange->user_id === (int) $request->user()->id, 404);

        if (! $classChange->isPending()) {
            return back()->with('error', 'Cette demande a déjà été traitée.');
        }

        $classChange->update(['status' => ClassChangeRequest::CANCELLED]);

        return back()->with('status', 'Demande de changement de classe annulée.');
    }
}
