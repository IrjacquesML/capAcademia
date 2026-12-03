<?php

namespace App\Http\Middleware;

use App\Services\MaintenanceFeeService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bloque l'accès aux cours d'un étudiant dont les frais de maintenance de la période sont impayés
 * après le délai de grâce. Le profil, l'accueil, la progression et la page de paiement restent ouverts.
 */
class EnsureMaintenanceFeePaid
{
    public function __construct(private readonly MaintenanceFeeService $fees) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $this->fees->isBlocked($user)) {
            $message = $this->fees->status($user)['message'];

            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $message, 'code' => 'maintenance_fee_required'], 402);
            }

            return redirect()->route('payments.show')->with('error', $message);
        }

        return $next($request);
    }
}
