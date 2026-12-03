<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Suppression de son propre compte par l'utilisateur (exigence Play Store) : compte, progression,
 * résultats, photo et sessions mobiles effacés. Les paiements déjà faits restent (nom du payeur conservé).
 * Un super administrateur ne peut pas supprimer son compte ainsi (la plateforme resterait sans gestionnaire).
 */
class AccountDeletionService
{
    /**
     * Vérifie que la suppression est permise (rôle, mot de passe), sans rien supprimer.
     *
     * @throws ValidationException
     */
    public function ensureDeletable(User $user, string $password): void
    {
        if ($user->isSuperAdmin()) {
            throw ValidationException::withMessages([
                'password' => 'Un super administrateur ne peut pas supprimer son propre compte.',
            ]);
        }

        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['password' => 'Mot de passe incorrect.']);
        }
    }

    /**
     * @throws ValidationException
     */
    public function delete(User $user, string $password): void
    {
        $this->ensureDeletable($user, $password);

        $photo = $user->profile_photo_path;
        $user->tokens()->delete();
        $user->delete();

        if ($photo) {
            Storage::disk('public')->delete($photo);
        }
        Storage::disk('public')->deleteDirectory('profile-photos/'.$user->id);

        Log::info('Compte supprimé par son titulaire.', ['user_id' => $user->id]);
    }
}
