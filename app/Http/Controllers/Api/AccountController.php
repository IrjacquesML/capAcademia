<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AccountDeletionService;
use App\Support\PlatformSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    /**
     * Suppression de son propre compte depuis l'application (mot de passe demandé pour confirmer).
     */
    public function destroy(Request $request, AccountDeletionService $deletion): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string']]);
        $deletion->delete($request->user(), $data['password']);

        return response()->json(['message' => 'Votre compte et vos données ont été supprimés.']);
    }

    /**
     * Identité, coordonnées et pied de page de la plateforme (public : affichés dès l'écran de connexion).
     */
    public function settings(PlatformSettings $settings): JsonResponse
    {
        return response()->json([
            'platform' => [
                'name' => $settings->name(),
                'tagline' => $settings->string('platform_tagline'),
                'institution' => $settings->string('institution_name'),
                'logo_url' => $settings->logoUrl(),
            ],
            'contact' => [
                'email' => $settings->string('contact_email'),
                'phone' => $settings->string('contact_phone'),
                'whatsapp' => $settings->string('contact_whatsapp'),
                'address' => $settings->string('contact_address'),
            ],
            'footer' => [
                'text' => $settings->string('footer_text'),
                'credit' => $settings->string('footer_credit'),
            ],
            'privacy_url' => route('privacy'),
        ]);
    }
}
