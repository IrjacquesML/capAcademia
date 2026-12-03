<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    | IA pédagogique (Claude, Anthropic). Sans clé, les fonctions IA sont
    | masquées et le brevet utilise une appréciation standard.
    */
    // Fournisseur de l'IA pédagogique : 'gemini' (Google) ou 'anthropic' (Claude).
    'ai' => [
        'provider' => env('AI_PROVIDER', 'anthropic'),
        // Reprise d'une interrogation avec un questionnaire généré par l'IA, côté étudiant.
        // Désactivée : l'étudiant refait l'interrogation officielle, dont les questions changent à chaque tentative.
        'student_retake' => (bool) env('AI_STUDENT_RETAKE', false),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.8-flash'),
        // Modèles de secours (séparés par des virgules), essayés si le principal est surchargé (503).
        'fallback_models' => array_values(array_filter(array_map('trim', explode(',', (string) env('GEMINI_FALLBACK_MODELS', 'gemini-3.6-flash,gemini-3.5-flash-lite'))))),
        'effort' => env('GEMINI_EFFORT', 'medium'),
        'timeout' => (float) env('GEMINI_TIMEOUT', 300),
    ],

    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-opus-5-5'),
        'effort' => env('ANTHROPIC_EFFORT', 'medium'),
        'timeout' => (float) env('ANTHROPIC_TIMEOUT', 300),
    ],

];
