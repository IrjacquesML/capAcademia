<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * IA pédagogique basée sur Google Gemini (Interactions API, appel REST sans état).
 * Sortie JSON contrainte par le schéma (response_format) : même contrat que ClaudeAiGenerator.
 */
class GeminiAiGenerator implements AiGenerator
{
    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/interactions';

    /** Plafond de sortie des modèles Gemini (réflexion incluse). */
    private const MAX_OUTPUT_TOKENS = 65536;

    public function __construct(
        private readonly ?string $apiKey,
        private readonly string $model,
        private readonly string $defaultEffort,
        private readonly float $timeout,
        /** @var list<string> modèles essayés, dans l'ordre, si les précédents sont saturés */
        private readonly array $fallbackModels = [],
    ) {}

    public function isConfigured(): bool
    {
        return filled($this->apiKey);
    }

    public function json(string $system, string $prompt, array $schema, int $maxTokens = 16000, ?string $effort = null): array
    {
        if (! $this->isConfigured()) {
            throw AiGenerationException::notConfigured();
        }

        // Chaque modèle Gemini a ses propres quotas : si l'un est saturé (503) ou a épuisé
        // son quota (429), on passe au suivant. Un modèle à court de quota est mis de côté
        // une heure pour ne pas gaspiller de requêtes.
        $models = array_values(array_unique(array_filter([$this->model, ...$this->fallbackModels])));
        $available = array_values(array_filter($models, fn (string $m): bool => ! Cache::has(self::exhaustedKey($m))));
        $response = null;

        foreach ($available ?: $models as $model) {
            $response = $this->send($model, $system, $prompt, $schema, $maxTokens, $effort);

            if ($response->status() === 503) {
                Log::warning('IA : modèle Gemini surchargé.', ['model' => $model]);

                continue;
            }

            if ($response->status() === 429) {
                Log::warning('IA : quota Gemini atteint pour ce modèle.', ['model' => $model, 'message' => $response->json('error.message')]);
                Cache::put(self::exhaustedKey($model), true, now()->addHour());

                continue;
            }

            break;
        }

        if ($response->failed()) {
            throw $this->errorFor($response);
        }

        return $this->decode($response);
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private function send(string $model, string $system, string $prompt, array $schema, int $maxTokens, ?string $effort): Response
    {
        try {
            return Http::withHeaders(['x-goog-api-key' => (string) $this->apiKey])
                ->acceptJson()
                ->timeout((int) ceil($this->timeout))
                ->retry(
                    times: [5000, 20000],
                    when: fn ($e): bool => $e instanceof RequestException && $e->response->status() === 503,
                    throw: false,
                )
                ->post(self::ENDPOINT, [
                    'model' => $model,
                    'system_instruction' => $system,
                    'input' => $prompt,
                    // Appel ponctuel : rien n'est conservé côté Google.
                    'store' => false,
                    'generation_config' => [
                        // Le plafond inclut les jetons de réflexion : on laisse de la marge.
                        'max_output_tokens' => min(self::MAX_OUTPUT_TOKENS, max(4096, $maxTokens * 2)),
                        'thinking_level' => $this->thinkingLevel($effort ?? $this->defaultEffort),
                    ],
                    'response_format' => [
                        'type' => 'text',
                        'mime_type' => 'application/json',
                        'schema' => $schema,
                    ],
                ]);
        } catch (ConnectionException $e) {
            Log::error('IA : Gemini injoignable.', ['message' => $e->getMessage()]);
            throw AiGenerationException::unavailable();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(Response $response): array
    {
        $status = (string) $response->json('status');

        if ($status === 'incomplete') {
            Log::warning('IA : réponse Gemini tronquée (max_output_tokens).', ['model' => $this->model]);
            throw new AiGenerationException('Le contenu demandé est trop long pour être généré d’un coup. Réduisez le nombre de chapitres ou de questions.');
        }

        if ($status !== 'completed') {
            Log::error('IA : interaction Gemini non terminée.', ['status' => $status, 'errors' => $response->json('errors')]);
            throw AiGenerationException::unavailable();
        }

        $text = collect($response->json('steps', []))
            ->where('type', 'model_output')
            ->flatMap(fn (array $step): array => $step['content'] ?? [])
            ->where('type', 'text')
            ->pluck('text')
            ->implode('');

        if (trim($text) === '') {
            // Pas de texte malgré une interaction terminée : le plus souvent un blocage de sécurité.
            Log::warning('IA : réponse Gemini vide.', ['errors' => $response->json('errors')]);
            throw AiGenerationException::refused();
        }

        $data = json_decode($text, true);

        if (! is_array($data)) {
            Log::warning('IA : JSON Gemini invalide.', ['extrait' => mb_substr($text, 0, 300)]);
            throw AiGenerationException::invalidResponse();
        }

        return $data;
    }

    private static function exhaustedKey(string $model): string
    {
        return 'ai:gemini:quota-epuise:'.$model;
    }

    private function thinkingLevel(string $effort): string
    {
        return match ($effort) {
            'low' => 'low',
            'medium' => 'medium',
            default => 'high',
        };
    }

    private function isDailyQuota(Response $response): bool
    {
        $code = (string) $response->json('error.code');
        $message = mb_strtolower((string) $response->json('error.message'));

        return $code === 'quota_exceeded' || str_contains($message, 'per day');
    }

    private function errorFor(Response $response): AiGenerationException
    {
        $code = (string) $response->json('error.code');
        Log::error('IA : appel Gemini en échec.', [
            'http' => $response->status(),
            'code' => $code,
            'message' => $response->json('error.message'),
        ]);

        return match (true) {
            $response->status() === 401 || $code === 'authentication' => new AiGenerationException('La clé de l’assistant IA est invalide. Contactez l’administrateur.'),
            $response->status() === 429 && $this->isDailyQuota($response) => new AiGenerationException('Le quota gratuit du jour de l’IA Google est épuisé pour tous les modèles configurés. Il se renouvelle chaque jour à minuit, heure du Pacifique (8 h ou 9 h UTC) ; réduisez le nombre de chapitres ou réessayez demain.'),
            $response->status() === 429 => AiGenerationException::rateLimited(),
            in_array($response->status(), [402, 403], true) || $code === 'failed_precondition' => new AiGenerationException('Le compte de l’assistant IA n’est pas autorisé (facturation ou quota). Contactez l’administrateur.'),
            $code === 'model_not_found' => new AiGenerationException('Le modèle d’IA configuré est introuvable. Vérifiez GEMINI_MODEL.'),
            $response->status() === 503 => AiGenerationException::overloaded(),
            default => AiGenerationException::unavailable(),
        };
    }
}
