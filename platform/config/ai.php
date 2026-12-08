<?php

/*
 * AI providers (brief §14/§15). Keys are never stored in code: they come from Admin › Partner AI › Setări
 * (encrypted in the database with APP_KEY) or, as a fallback, from the server .env.
 * Prices are USD per 1M tokens and are only used to ESTIMATE costs; the administrator can correct them
 * in the settings page. Prices are pre-filled only where they were verified (Anthropic); for OpenAI and
 * Gemini the administrator enters the price of the chosen model from the provider's price list.
 */
return [
    'providers' => [
        'anthropic' => [
            'label' => 'Anthropic Claude',
            'endpoint' => rtrim(env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com'), '/').'/v1/messages', // ANTHROPIC_BASE_URL: optional gateway/proxy
            'version' => '2026-10-21',
            'env_key' => env('ANTHROPIC_API_KEY'),
            'default_model' => 'claude-opus-5-5',
            'models' => [
                'claude-opus-5-5' => ['label' => 'Claude Opus 5.5 (implicit)', 'in' => 4.00, 'out' => 20.00, 'cache_read' => 0.20, 'fallbacks' => true],
                'claude-sonnet-5-5' => ['label' => 'Claude Sonnet 5.5', 'in' => 2.00, 'out' => 10.00, 'cache_read' => 0.10, 'fallbacks' => true],
                'claude-haiku-5-5' => ['label' => 'Claude Haiku 5.5', 'in' => 0.10, 'out' => 0.50, 'cache_read' => null, 'fallbacks' => false],
            ],
        ],
        'openai' => [
            'label' => 'OpenAI',
            'endpoint' => 'https://api.openai.com/v1/chat/completions',
            'env_key' => env('OPENAI_API_KEY'),
            'default_model' => null,
            'models' => [],
        ],
        'gemini' => [
            'label' => 'Google Gemini',
            'endpoint' => 'https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent',
            'env_key' => env('GEMINI_API_KEY'),
            'default_model' => null,
            'models' => [],
        ],
    ],

    'google_places' => [
        'endpoint' => 'https://places.googleapis.com/v1/places:searchText',
        'env_key' => env('GOOGLE_PLACES_API_KEY'),
    ],

    'timeout' => 60,
];
