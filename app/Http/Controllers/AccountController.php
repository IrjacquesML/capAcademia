<?php

namespace App\Http\Controllers;

use App\Services\AccountDeletionService;
use App\Support\PlatformSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AccountController extends Controller
{
    /**
     * Suppression de son propre compte (mot de passe demandé pour confirmer).
     */
    public function destroy(Request $request, AccountDeletionService $deletion): RedirectResponse
    {
        $data = $request->validateWithBag('deleteAccount', ['password' => ['required', 'string']]);

        $user = $request->user();

        try {
            $deletion->ensureDeletable($user, $data['password']);
        } catch (ValidationException $e) {
            $e->errorBag = 'deleteAccount';

            throw $e;
        }

        // Déconnexion AVANT la suppression : la déconnexion réenregistre l'utilisateur (jeton « se souvenir
        // de moi »), ce qui recréerait le compte s'il était déjà effacé.
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $deletion->delete($user, $data['password']);

        return redirect()->route('login')->with('status', 'Votre compte et vos données ont été supprimés.');
    }

    /**
     * Politique de confidentialité (page publique, lien demandé par le Play Store).
     */
    public function privacy(PlatformSettings $settings): View
    {
        return view('legal.privacy', ['policy' => $settings->privacyPolicy()]);
    }
}
