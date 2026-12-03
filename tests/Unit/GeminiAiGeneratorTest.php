<?php

namespace Tests\Unit;

use App\Services\Ai\AiGenerationException;
use App\Services\Ai\AiGenerator;
use App\Services\Ai\GeminiAiGenerator;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class GeminiAiGeneratorTest extends TestCase
{
    private function generator(?string $key = 'test-key'): GeminiAiGenerator
    {
        return new GeminiAiGenerator($key, 'gemini-3.8-flash', 'medium', 30);
    }

    private function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['ok' => ['type' => 'boolean']],
            'required' => ['ok'],
            'additionalProperties' => false,
        ];
    }

    public function test_it_sends_a_stateless_structured_request_and_decodes_the_json(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'id' => 'abc',
                'status' => 'completed',
                'steps' => [
                    ['type' => 'thought', 'summary' => []],
                    ['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"ok": true}']]],
                ],
            ]),
        ]);

        $data = $this->generator()->json('système', 'consigne', $this->schema(), 1000, 'low');

        $this->assertSame(['ok' => true], $data);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://generativelanguage.googleapis.com/v1beta/interactions'
                && $request->hasHeader('x-goog-api-key', 'test-key')
                && $request['model'] === 'gemini-3.8-flash'
                && $request['system_instruction'] === 'système'
                && $request['input'] === 'consigne'
                && $request['store'] === false
                && $request['generation_config']['thinking_level'] === 'low'
                && $request['response_format']['mime_type'] === 'application/json'
                && $request['response_format']['schema']['required'] === ['ok'];
        });
    }

    public function test_an_invalid_key_gives_a_clear_message(): void
    {
        Http::fake(['*' => Http::response(['error' => ['code' => 'authentication', 'message' => 'bad key']], 401)]);

        $this->expectException(AiGenerationException::class);
        $this->expectExceptionMessage('clé de l’assistant IA est invalide');

        $this->generator()->json('s', 'p', $this->schema());
    }

    public function test_a_daily_quota_on_every_model_gives_a_clear_message(): void
    {
        Http::fake(['*' => Http::response(['error' => ['code' => 'too_many_requests', 'message' => 'limit: 20 requests per day on Free Tier']], 429)]);

        $this->expectExceptionMessage('quota gratuit du jour');

        $this->generator()->json('s', 'p', $this->schema());
    }

    public function test_a_model_out_of_quota_hands_over_to_the_next_and_is_skipped_afterwards(): void
    {
        Cache::flush();
        Http::fake(function (Request $request) {
            return $request['model'] === 'principal'
                ? Http::response(['error' => ['code' => 'too_many_requests', 'message' => '20 requests per day']], 429)
                : Http::response(['id' => 'z', 'status' => 'completed', 'steps' => [
                    ['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"ok": true}']]],
                ]]);
        });

        $generator = new GeminiAiGenerator('k', 'principal', 'medium', 30, ['secours']);

        $this->assertSame(['ok' => true], $generator->json('s', 'p', $this->schema()));
        $this->assertSame(['ok' => true], $generator->json('s', 'p', $this->schema()));

        // 1er appel : principal (429) puis secours ; 2e appel : directement le secours.
        Http::assertSentCount(3);
    }

    public function test_a_per_minute_limit_is_transient(): void
    {
        Http::fake(['*' => Http::response(['error' => ['code' => 'rate_limit_exceeded', 'message' => 'per minute']], 429)]);

        try {
            $this->generator()->json('s', 'p', $this->schema());
            $this->fail('Exception attendue.');
        } catch (AiGenerationException $e) {
            $this->assertTrue($e->transient);
        }
    }

    public function test_a_truncated_answer_is_reported(): void
    {
        Http::fake(['*' => Http::response(['id' => 'x', 'status' => 'incomplete', 'steps' => []])]);

        $this->expectExceptionMessage('trop long');

        $this->generator()->json('s', 'p', $this->schema());
    }

    public function test_an_overloaded_model_falls_back_to_the_backup_model(): void
    {
        Sleep::fake();

        Http::fake(function (Request $request) {
            return $request['model'] === 'gemini-3.8-flash'
                ? Http::response(['error' => ['code' => 'service_unavailable', 'message' => 'high demand']], 503)
                : Http::response([
                    'id' => 'y',
                    'status' => 'completed',
                    'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"ok": true}']]]],
                ]);
        });

        $generator = new GeminiAiGenerator('k', 'gemini-3.8-flash', 'medium', 30, ['gemini-3.6-flash']);

        $this->assertSame(['ok' => true], $generator->json('s', 'p', $this->schema()));
        Http::assertSentCount(4); // 3 essais sur le modèle principal, puis le secours
    }

    public function test_when_every_model_is_overloaded_the_error_is_transient(): void
    {
        Sleep::fake();
        Http::fake(['*' => Http::response(['error' => ['code' => 'service_unavailable', 'message' => 'high demand']], 503)]);

        try {
            (new GeminiAiGenerator('k', 'a', 'medium', 30, ['b']))->json('s', 'p', $this->schema());
            $this->fail('Exception attendue.');
        } catch (AiGenerationException $e) {
            $this->assertTrue($e->transient);
        }

        Http::assertSentCount(6);
    }

    public function test_without_key_it_is_not_configured(): void
    {
        $this->assertFalse($this->generator(null)->isConfigured());
    }

    public function test_the_provider_setting_selects_gemini(): void
    {
        config(['services.ai.provider' => 'gemini', 'services.gemini.api_key' => 'k']);
        $this->app->forgetInstance(AiGenerator::class);

        $this->assertInstanceOf(GeminiAiGenerator::class, $this->app->make(AiGenerator::class));
    }
}
