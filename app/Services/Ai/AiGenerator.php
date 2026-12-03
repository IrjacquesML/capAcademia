<?php

namespace App\Services\Ai;

/**
 * Contrat minimal de l'IA pédagogique : une consigne, un schéma JSON, une réponse décodée.
 * Implémentations : GeminiAiGenerator et ClaudeAiGenerator (choix via AI_PROVIDER) ; les tests injectent une fausse IA.
 */
interface AiGenerator
{
    public function isConfigured(): bool;

    /**
     * @param  array<string, mixed>  $schema  JSON Schema (objet racine, additionalProperties=false)
     * @return array<string, mixed>
     *
     * @throws AiGenerationException
     */
    public function json(string $system, string $prompt, array $schema, int $maxTokens = 16000, ?string $effort = null): array;
}
