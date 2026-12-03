<?php

namespace App\Console\Commands;

use App\Services\Ai\AiGenerationException;
use App\Services\Ai\AiGenerator;
use Illuminate\Console\Command;

/**
 * Vérifie que l'assistant IA (Gemini ou Claude) est configuré et joignable,
 * avec un appel minimal (quelques jetons) à l'API du fournisseur choisi.
 */
class AiCheckCommand extends Command
{
    protected $signature = 'app:ai-check {--no-call : Vérifier seulement la configuration, sans appeler l’API}';

    protected $description = 'Vérifier la configuration et la connexion de l’assistant IA';

    public function handle(AiGenerator $ai): int
    {
        $provider = config('services.ai.provider') === 'gemini' ? 'gemini' : 'anthropic';
        $keyName = $provider === 'gemini' ? 'GEMINI_API_KEY' : 'ANTHROPIC_API_KEY';
        $key = (string) config("services.$provider.api_key");

        $this->line('Fournisseur : '.$provider);
        $this->line('Modèle  : '.config("services.$provider.model"));
        $this->line('Effort  : '.config("services.$provider.effort"));
        $this->line('Clé API : '.($key !== '' ? 'renseignée (…'.substr($key, -4).')' : 'absente'));

        if (! $ai->isConfigured()) {
            $this->error($keyName.' est vide. Renseignez-la dans .env puis lancez « php artisan config:clear ».');

            return self::FAILURE;
        }

        if ($this->option('no-call')) {
            $this->info('Configuration présente (aucun appel effectué).');

            return self::SUCCESS;
        }

        $this->line('Appel de test à l’API…');

        try {
            $data = $ai->json(
                system: 'Tu réponds uniquement avec le JSON demandé.',
                prompt: 'Réponds avec {"ok": true}.',
                schema: [
                    'type' => 'object',
                    'properties' => ['ok' => ['type' => 'boolean']],
                    'required' => ['ok'],
                    'additionalProperties' => false,
                ],
                maxTokens: 1024,
                effort: 'low',
            );
        } catch (AiGenerationException $e) {
            $this->error('Échec : '.$e->getMessage().' (détails dans storage/logs/laravel.log)');

            return self::FAILURE;
        }

        if (($data['ok'] ?? false) !== true) {
            $this->error('Réponse inattendue de l’API.');

            return self::FAILURE;
        }

        $this->info('L’assistant IA fonctionne.');

        return self::SUCCESS;
    }
}
