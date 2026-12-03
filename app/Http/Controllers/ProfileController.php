<?php

namespace App\Http\Controllers;

use App\Models\ClassChangeRequest;
use App\Support\AcademicChoices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\File;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $user->loadMissing(['faculty:id,name', 'option:id,name', 'promotion:id,name']);

        $classChange = null;
        $classChoices = null;

        if ($user->isStudent()) {
            // Dernière demande de changement de classe (en attente ou récemment traitée).
            $classChange = $user->classChangeRequests()
                ->with(['faculty', 'option', 'promotion', 'fromFaculty', 'fromOption', 'fromPromotion'])
                ->whereIn('status', [ClassChangeRequest::PENDING, ClassChangeRequest::APPROVED, ClassChangeRequest::REJECTED])
                ->latest()
                ->first();

            $classChoices = AcademicChoices::forCascade();
        }

        return view('profile.show', compact('user', 'classChange', 'classChoices'));
    }

    public function updatePhoto(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'photo' => ['required', File::image()->max('2mb')->types(['jpg', 'jpeg', 'png', 'webp'])],
        ]);

        $user = $request->user();
        $oldPath = $user->profile_photo_path;
        $user->profile_photo_path = $data['photo']->storePublicly('profile-photos/'.$user->id, 'public');
        $user->save();

        if ($oldPath) {
            Storage::disk('public')->delete($oldPath);
        }

        return back()->with('status', 'Photo de profil mise à jour.');
    }

    public function deletePhoto(Request $request): RedirectResponse
    {
        $user = $request->user();
        $oldPath = $user->profile_photo_path;
        $user->profile_photo_path = null;
        $user->save();

        if ($oldPath) {
            Storage::disk('public')->delete($oldPath);
        }

        return back()->with('status', 'Photo de profil supprimée.');
    }
}
