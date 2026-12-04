<?php

return [
    // Claude API key: only in the server's .env (never in the database or the repository). Empty = Claude unavailable.
    'anthropic_key' => env('ANTHROPIC_API_KEY'),

    // Key for "Another cloud model" (Gemini, Groq, OpenRouter, Mistral, OpenAI or any OpenAI-compatible service): .env only.
    'cloud_key' => env('AI_CLOUD_API_KEY'),

    // OpenAI-compatible services: name, address and usual models [text, vision]. Services rename and retire models; Setup →
    // Settings → AI can name another. Free plans change too: see each service's pricing page. `fallback` / `vision_fallback`:
    // a lighter model of the same service that answers when the chosen one stays busy (it must take tools, and pictures for
    // vision). `options`: what a model needs sent with it. All checked on the services' own model and deprecation pages
    // on 2026-12-04 (Groq's Llama models and OpenRouter's Llama 3.3 / Gemma 3 free models were gone by then).
    'cloud_services' => [
        'gemini' => ['label' => 'Google Gemini', 'url' => 'https://generativelanguage.googleapis.com/v1beta/openai', 'model' => 'gemini-3.8-flash', 'vision' => 'gemini-3.8-flash',
            'fallback' => 'gemini-3.5-flash-lite', 'vision_fallback' => 'gemini-3.5-flash-lite'],
        // Groq has no production model that reads pictures: invoice scanning uses its preview one, which may change at short notice.
        'groq' => ['label' => 'Groq', 'url' => 'https://api.groq.com/openai/v1', 'model' => 'openai/gpt-oss-120b', 'vision' => 'qwen/qwen3.8-27b',
            'fallback' => 'openai/gpt-oss-20b'],
        'openrouter' => ['label' => 'OpenRouter', 'url' => 'https://openrouter.ai/api/v1', 'model' => 'google/gemma-4-31b-it:free', 'vision' => 'google/gemma-4-31b-it:free',
            'fallback' => 'google/gemma-4-26b-a4b-it:free', 'vision_fallback' => 'google/gemma-4-26b-a4b-it:free'],
        'mistral' => ['label' => 'Mistral', 'url' => 'https://api.mistral.ai/v1', 'model' => 'mistral-small-latest', 'vision' => 'mistral-small-latest',
            'fallback' => 'ministral-8b-latest', 'vision_fallback' => 'ministral-8b-latest'],
        // gpt-4o-mini shuts down on 2027-01-14. gpt-6-luna takes tools in this (Chat Completions) format only without reasoning.
        'openai' => ['label' => 'OpenAI', 'url' => 'https://api.openai.com/v1', 'model' => 'gpt-6-luna', 'vision' => 'gpt-6-luna',
            'options' => ['gpt-6-luna' => ['reasoning_effort' => 'none']]],
    ],

    // USD per million tokens [input, output], for the monthly budget. Check the Anthropic price list when changing models.
    'claude_prices' => [
        'default' => [3.0, 15.0],
        'claude-sonnet-5-5' => [3.0, 15.0],
        'claude-haiku-5-5' => [1.0, 5.0],
        'claude-opus-5-5' => [15.0, 75.0],
    ],
];
