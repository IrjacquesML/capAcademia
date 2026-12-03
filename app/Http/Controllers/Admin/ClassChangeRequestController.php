<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\ClassChangeRequest;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Côté administration : traiter les demandes de changement de classe des étudiants gérés.
 */
class ClassChangeRequestController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $admin = $request->user();
        $relations = ['user:id,name,email,faculty_id,role', 'faculty', 'option', 'promotion', 'fromFaculty', 'fromOption', 'fromPromotion', 'reviewer:id,name'];

        $pending = ClassChangeRequest::query()
            ->reviewableBy($admin)
            ->where('status', ClassChangeRequest::PENDING)
            ->with($relations)
            ->oldest()
            ->get();

        $recent = ClassChangeRequest::query()
            ->reviewableBy($admin)
            ->whereIn('status', [ClassChangeRequest::APPROVED, ClassChangeRequest::REJECTED])
            ->with($relations)
            ->latest('reviewed_at')
            ->limit(20)
            ->get();

        return view('admin.class-changes.index', compact('pending', 'recent'));
    }

    public function approve(Request $request, ClassChangeRequest $classChange): RedirectResponse
    {
        $classChange = $this->reviewable($request, $classChange);

        if (! $classChange->isPending()) {
            return back()->with('error', 'Cette demande a déjà été traitée.');
        }

        $student = $classChange->user;

        DB::transaction(function () use ($request, $classChange, $student): void {
            $student->forceFill([
                'faculty_id' => $classChange->faculty_id,
                'option_id' => $classChange->option_id,
                'promotion_id' => $classChange->promotion_id,
            ])->save();

            $classChange->update([
                'status' => ClassChangeRequest::APPROVED,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => $request->filled('review_note') ? trim((string) $request->input('review_note')) : null,
            ]);
        });

        $this->audit->record($student, AuditAction::ClassChangeApproved, [
            'class_change_request_id' => $classChange->id,
            'from' => $classChange->fromLabel(),
            'to' => $classChange->targetLabel(),
        ], $request->user());

        return back()->with('status', "Changement de classe accepté pour {$student->name}.");
    }

    public function reject(Request $request, ClassChangeRequest $classChange): RedirectResponse
    {
        $classChange = $this->reviewable($request, $classChange);

        if (! $classChange->isPending()) {
            return back()->with('error', 'Cette demande a déjà été traitée.');
        }

        $data = $request->validate(['review_note' => ['nullable', 'string', 'max:1000']]);

        $classChange->update([
            'status' => ClassChangeRequest::REJECTED,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_note' => filled($data['review_note'] ?? null) ? trim($data['review_note']) : null,
        ]);

        $this->audit->record($classChange->user, AuditAction::ClassChangeRejected, [
            'class_change_request_id' => $classChange->id,
            'to' => $classChange->targetLabel(),
        ], $request->user());

        return back()->with('status', "Demande de {$classChange->user->name} refusée.");
    }

    /**
     * Un administrateur ne traite que les demandes des étudiants qu'il gère.
     */
    private function reviewable(Request $request, ClassChangeRequest $classChange): ClassChangeRequest
    {
        $classChange->load(['user', 'faculty', 'option', 'promotion', 'fromFaculty', 'fromOption', 'fromPromotion']);

        abort_unless($classChange->user !== null && $request->user()->canManageUser($classChange->user), 404);

        return $classChange;
    }
}
