<?php

declare(strict_types=1);

/*
 * Claude, for the AI features (SPEC §20, ADR 0014). Each group turns AI on with the Pennant flag `ai`; the driver
 * decides who answers. `fake` answers from the text itself, costs nothing and never leaves the server: development,
 * tests and the public demo. `anthropic` calls Claude with the official PHP SDK.
 */
return [
    'driver' => env('AI_DRIVER', 'fake'),

    'anthropic' => [
        // Read here, not by the SDK from the environment, so it still works once the config is cached.
        'key' => env('ANTHROPIC_API_KEY'),
        // Seconds per attempt. Adaptive thinking on a long set of minutes can take a minute or two.
        // Answers are streamed: the timeout is the wait for the answer to start, the read timeout a stall mid-answer.
        'timeout' => (int) env('AI_TIMEOUT', 60),
        'read_timeout' => (int) env('AI_READ_TIMEOUT', 120),
    ],

    'model' => env('AI_MODEL', 'claude-opus-5-5'),

    // low, medium, high, xhigh or max. Opus 5.5 defaults to medium; it is set on every request so a change of model
    // can't change it silently. Measured against the evals before raising (docs/ai-evals.md).
    'effort' => env('AI_EFFORT', 'medium'),

    // Server-side fallbacks: a request the model declines is retried on the model Anthropic names for that kind of
    // refusal, instead of simply stopping (SPEC §20).
    'fallbacks' => (bool) env('AI_FALLBACKS', true),

    // A new group's AI starts on or off; each group can be switched with `php artisan ai:switch`.
    'enabled_by_default' => (bool) env('AI_ENABLED_BY_DEFAULT', false),

    // Tokens per group per calendar month (in the group's time zone): input, output and cache writes. A request
    // that would start after the cap is refused before anything is sent. Plans will set their own (SPEC §18).
    'monthly_token_cap' => (int) env('AI_MONTHLY_TOKEN_CAP', 500000),
];
