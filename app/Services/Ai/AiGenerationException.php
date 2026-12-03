<?php

namespace App\Services\Ai;

use RuntimeException;

/**
 * Erreur IA présentable à l'utilisateur (message en français, sans détail technique sensible).
 */
class AiGenerationException extends RuntimeException
{
    /** Vrai si l'erreur est passagère (fournisseur saturé) : la demande peut être relancée plus tard. */
    public bool $transient = false;

    /** Limite par minute atteinte : passagère, la rédaction peut être relancée un peu plus tard. */
    public static function rateLimited(): self
    {
        $e = new self('L’assistant IA a atteint sa limite de requêtes par minute. Réessayez dans une minute.');
        $e->transient = true;

        return $e;
    }

    public static function overloaded(): self
    {
        $e = new self('Les serveurs de l’IA sont surchargés en ce moment. Réessayez dans quelques minutes.');
        $e->transient = true;

        return $e;
    }

    public static function notConfigured(): self
    {
        return new self('L’assistant IA n’est pas configuré (clé API manquante : GEMINI_API_KEY ou ANTHROPIC_API_KEY selon AI_PROVIDER).');
    }

    public static function unavailable(): self
    {
        return new self('L’assistant IA est momentanément indisponible. Réessayez dans quelques instants.');
    }

    public static function invalidResponse(): self
    {
        return new self('L’assistant IA a renvoyé une réponse inexploitable. Réessayez.');
    }

    public static function refused(): self
    {
        return new self('L’assistant IA a refusé de traiter cette demande. Reformulez le sujet.');
    }
}
