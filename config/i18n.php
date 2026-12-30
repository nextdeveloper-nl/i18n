<?php

return [
    'scopes'    =>  [
        'global'    =>  [
            '\NextDeveloper\IAM\Database\Scopes\AuthorizationScope'
        ]
    ],
    'services' => [
        // PlusClouds AI gateway: OpenAI-compatible, model aliases with gateway-side fallbacks.
        'ai_gateway'    => [
            'url'             => env('AI_GATEWAY_URL', 'https://ai2.plusclouds.com/ai/v1'),
            // sk-pc-... API key; runs are billed to the key's account.
            'key'             => env('AI_GATEWAY_KEY'),
            // Model alias on the gateway.
            'model'           => env('AI_TRANSLATION_MODEL', 'leo4-translation'),
            'max_tokens'      => env('AI_TRANSLATION_MAX_TOKENS', 8192),
            'timeout'         => env('AI_TRANSLATION_TIMEOUT', 120),
            'connect_timeout' => env('AI_TRANSLATION_CONNECT_TIMEOUT', 10),
        ],
        'claude'    => [
            'url'        => env('CLAUDE_URL', 'https://api.anthropic.com/v1/'),
            'key'        => env('CLAUDE_KEY'),
            'model'      => env('CLAUDE_MODEL', 'claude-sonnet-4-6'),
            'max_tokens' => env('CLAUDE_MAX_TOKENS', 8192),
            'version'    => env('CLAUDE_VERSION', '2023-06-01'),
        ],
        'llmocean'  => [
            'url'               => env('LLM_OCEAN_URL', 'https://llm.greenference.com/v1/'),
            'key'               => env('LLM_OCEAN_KEY'),
            'model'             => env('LLM_OCEAN_MODEL', 'plusclouds/i18n-translator'),
            'max_tokens'        => env('LLM_OCEAN_MAX_TOKENS', 8192),
            'temperature'       => env('LLM_OCEAN_TEMPERATURE', 0.3),
            'timeout'           => env('LLM_OCEAN_TIMEOUT', 120),
            'connect_timeout'   => env('LLM_OCEAN_CONNECT_TIMEOUT', 30),
            'retries'           => env('LLM_OCEAN_RETRIES', 2),
            'retry_delay_ms'    => env('LLM_OCEAN_RETRY_DELAY_MS', 500),
        ],
        'leotranslator'  => [
            'url'               => env('LEO_TRANSLATE_URL', 'http://185.255.172.20'),
            'key'               => env('LEO_TRANSLATE_KEY'),
            'timeout'           => env('LEO_TRANSLATE_TIMEOUT', 10),
            'connect_timeout'   => env('LEO_TRANSLATE_CONNECT_TIMEOUT', 5),
            'retries'           => env('LEO_TRANSLATE_RETRIES', 2),
            'retry_delay_ms'    => env('LEO_TRANSLATE_RETRY_DELAY_MS', 200),
        ],
    ],
    'translator' => [
        'default_model' => env('TRANSLATOR_MODEL', 'ai'),
    ],
    'domain'    =>  [
        'id'    =>  env('I18N_DOMAIN_ID')
    ],
    'translations'  =>  [
        'folder'    =>  base_path('/lang/vue/')
    ]
];
