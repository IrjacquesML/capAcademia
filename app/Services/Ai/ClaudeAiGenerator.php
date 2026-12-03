<?php

namespace App\Services\Ai;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\RateLimitException;
use Illuminate\Support\Facades\Log;

/**
 * IA pédagogique basée sur Claude (API Anthropic, SDK officiel).
 * Sorties structurées (JSON Schema) : la réponse est toujours un JSON valide conforme au schéma.
 */
class ClaudeAiGenerator implements AiGenerator
{
    private ?Client $client = null;

    public function __construct(
        private readonly ?string $apiKey,
        private readonly string $model,
        private readonly string $defaultEffort,
        private readonly float $timeout,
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

        try {
            $message = $this->client()->beta->messages->create(
                model: $this->model,
                maxTokens: $maxTokens,
                system: $system,
                messages: [
                    ['role' => 'user', 'content' => $prompt],
                ],
                outputConfig: [
                    'effort' => $effort ?? $this->defaultEffort,
                    'format' => [
                        'type' => 'json_schema',
                        'schema' => $schema,
                    ],
                ],
                // En cas de refus par les filtres de sécurité, l'API relance la demande sur le modèle de repli recommandé.
                betas: ['server-side-fallback-2026-07-01'],
                fallbacks: 'default',
                requestOptions: ['timeout' => $this->timeout],
            );
        } catch (AuthenticationException $e) {
            Log::error('IA : clé Anthropic refusée.', ['message' => $e->getMessage()]);
            throw new AiGenerationException('La clé de l’assistant IA est invalide. Contactez l’administrateur.', previous: $e);
        } catch (RateLimitException $e) {
            Log::warning('IA : limite de débit atteinte.', ['message' => $e->getMessage()]);
            throw new AiGenerationException('L’assistant IA est très sollicité. Réessayez dans une minute.', previous: $e);
        } catch (APIStatusException|APIConnectionException $e) {
            Log::error('IA : appel Anthropic en échec.', ['message' => $e->getMessage()]);
            throw AiGenerationException::unavailable();
        }

        if ($message->stopReason === 'refusal') {
            Log::warning('IA : demande refusée.', ['category' => $message->stopDetails?->category]);
            throw AiGenerationException::refused();
        }

        if ($message->stopReason === 'max_tokens') {
            Log::warning('IA : réponse tronquée (max_tokens).', ['max_tokens' => $maxTokens]);
            throw new AiGenerationException('Le contenu demandé est trop long pour être généré d’un coup. Réduisez le nombre de chapitres ou de questions.');
        }

        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $data = json_decode($block->text, true);
                if (is_array($data)) {
                    return $data;
                }
            }
        }

        throw AiGenerationException::invalidResponse();
    }

    private function client(): Client
    {
        return $this->client ??= new Client(apiKey: $this->apiKey);
    }
}
