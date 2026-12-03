<?php

namespace App\Providers;

use App\Listeners\RecordAuthenticationAudit;
use App\Models\Course;
use App\Services\Ai\AiGenerator;
use App\Services\Ai\ClaudeAiGenerator;
use App\Services\Ai\GeminiAiGenerator;
use App\Support\PlatformSettings;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Paramètres de la plateforme : lus une fois par requête (et mis en cache entre les requêtes).
        $this->app->singleton(PlatformSettings::class);

        $this->app->extend(
            ServeCommand::class,
            fn () => $this->app->make(\App\Console\Commands\ServeCommand::class),
        );

        $this->app->singleton(AiGenerator::class, fn () => config('services.ai.provider') === 'gemini'
            ? new GeminiAiGenerator(
                apiKey: config('services.gemini.api_key'),
                model: (string) config('services.gemini.model', 'gemini-3.8-flash'),
                defaultEffort: (string) config('services.gemini.effort', 'medium'),
                timeout: (float) config('services.gemini.timeout', 300),
                fallbackModels: (array) config('services.gemini.fallback_models', []),
            )
            : new ClaudeAiGenerator(
                apiKey: config('services.anthropic.api_key'),
                model: (string) config('services.anthropic.model', 'claude-opus-5-5'),
                defaultEffort: (string) config('services.anthropic.effort', 'medium'),
                timeout: (float) config('services.anthropic.timeout', 300),
            ));
    }

    public function boot(): void
    {
        RateLimiter::for('quiz-submissions', function (Request $request) {
            return Limit::perMinute(8)->by((string) $request->user()?->id);
        });

        // Chaque génération IA a un coût : on borne les reprises étudiantes et les générations staff.
        RateLimiter::for('ai-practice', function (Request $request) {
            return Limit::perHour(10)->by('practice:'.$request->user()?->id);
        });

        RateLimiter::for('ai-authoring', function (Request $request) {
            return Limit::perHour(30)->by('authoring:'.$request->user()?->id);
        });

        RateLimiter::for('api-login', function (Request $request) {
            return Limit::perMinute(10)->by((string) $request->ip());
        });

        RateLimiter::for('web-login', function (Request $request) {
            return Limit::perMinute(10)->by((string) $request->ip());
        });

        Event::listen(Login::class, [RecordAuthenticationAudit::class, 'handleLogin']);
        Event::listen(Logout::class, [RecordAuthenticationAudit::class, 'handleLogout']);
        Event::listen(Failed::class, [RecordAuthenticationAudit::class, 'handleFailed']);

        // Binding global : un ID de cours hors triplet académique renvoie 404, pas 403.
        Route::bind('course', function (string $value) {
            $user = auth('sanctum')->user() ?? auth()->user();
            abort_unless($user, 401);

            return Course::query()
                ->visibleTo($user)
                ->whereKey($value)
                ->firstOrFail();
        });
    }
}
