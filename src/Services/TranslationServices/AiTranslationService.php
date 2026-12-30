<?php

namespace NextDeveloper\I18n\Services\TranslationServices;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Support\Facades\Log;

/**
 * Translates text with the PlusClouds AI gateway: OpenAI-compatible chat completions
 * (POST {url}/chat/completions, Bearer sk-pc-... API key, billed to the key's account) with a
 * model alias, default `translation`, whose fallback chain is configured on the gateway.
 *
 * Replaces the LiteLLM translator: the LiteLLM proxy is retired.
 */
class AiTranslationService
{
    private const MAX_ATTEMPTS = 3;

    protected Client $client;

    /**
     * @throws \Exception If the AI gateway is not configured.
     */
    public function __construct(?Client $client = null)
    {
        if (!config('i18n.services.ai_gateway.url') || !config('i18n.services.ai_gateway.key')) {
            throw new \Exception('AI gateway is not configured properly (i18n.services.ai_gateway.url / key).');
        }

        $this->client = $client ?? new Client([
            'base_uri'        => rtrim(config('i18n.services.ai_gateway.url'), '/') . '/',
            'timeout'         => (int) config('i18n.services.ai_gateway.timeout', 120),
            'connect_timeout' => (int) config('i18n.services.ai_gateway.connect_timeout', 10),
            'headers'         => [
                'Authorization' => 'Bearer ' . config('i18n.services.ai_gateway.key'),
                'Accept'        => 'application/json',
            ],
        ]);
    }

    /**
     * Translates the given text to the specified target locale.
     *
     * Failures are thrown, not swallowed, so the caller does not store the untranslated text
     * as a translation.
     *
     * @param string $text The text to be translated.
     * @param string $targetLocale The target locale based on ISO-639-1 code.
     * @param string|null $sourceLocale The source locale based on ISO-639-1 code (optional).
     * @return string The translated text.
     * @throws GuzzleException If the gateway fails or answers no text.
     */
    public function translate(string $text, string $targetLocale, ?string $sourceLocale = null): string
    {
        if ($sourceLocale !== null && $this->normalizeLocale($sourceLocale) === $this->normalizeLocale($targetLocale)) {
            return $text;
        }

        $request = [
            'json' => [
                'model'       => config('i18n.services.ai_gateway.model') ?: 'leo4-translation',
                'messages'    => [
                    ['role' => 'system', 'content' => $this->buildTranslationPrompt($targetLocale, $sourceLocale)],
                    ['role' => 'user', 'content' => $text],
                ],
                'temperature' => 0.3,
                'reasoning_effort' => 'none', // Qwen fallbacks otherwise think until max_tokens
                'max_tokens'  => (int) config('i18n.services.ai_gateway.max_tokens', 8192),
            ],
        ];

        // 429 = rate or budget limit on the key: retry with backoff. 401 (bad key) and other
        // errors are not retried.
        for ($attempt = 1; ; $attempt++) {
            try {
                $response = $this->client->post('chat/completions', $request);
                break;
            } catch (ClientException $e) {
                if ($e->getResponse()->getStatusCode() === 429 && $attempt < self::MAX_ATTEMPTS) {
                    $retryAfter = (int) $e->getResponse()->getHeaderLine('Retry-After');
                    usleep(($retryAfter > 0 ? min($retryAfter, 10) * 1000 : 1000 * $attempt) * 1000);
                    continue;
                }

                Log::error('[i18n.AiTranslationService] AI gateway request failed: ' . $e->getMessage());

                throw $e;
            } catch (GuzzleException $e) {
                Log::error('[i18n.AiTranslationService] AI gateway request failed: ' . $e->getMessage());

                throw $e;
            }
        }

        $result = json_decode($response->getBody()->getContents(), true);
        $content = $result['choices'][0]['message']['content'] ?? null;
        $translation = is_string($content) ? trim((string) preg_replace('/<think>.*?<\/think>/is', '', $content)) : '';

        if ($translation === '') {
            Log::error('[i18n.AiTranslationService] AI gateway answered no translation.');

            throw new TransferException('AI gateway answered no translation.');
        }

        return $translation;
    }

    /**
     * Builds an optimized translation prompt for the AI model.
     *
     * @param string $targetLocale The target language code.
     * @param string|null $sourceLocale The source language code (optional).
     * @return string The system prompt for translation.
     */
    protected function buildTranslationPrompt(string $targetLocale, ?string $sourceLocale = null): string
    {
        $sourceInfo = $sourceLocale ? "from language code '$sourceLocale' " : "";

        return <<<PROMPT
You are a professional translator specializing in Cloud Service Provider (CSP) platforms and infrastructure software.

Context:
- All text originates from a cloud computing platform (similar to AWS, Azure, or Google Cloud)
- Users are IT professionals, DevOps engineers, system administrators, and cloud architects
- Terminology must match the standard cloud computing vocabulary used by major CSPs in the target language

Your task:
- Translate the provided text {$sourceInfo}to the language specified by ISO-639-1 code: '{$targetLocale}'
- Preserve the original meaning, tone, and intent of the text
- Maintain any formatting, punctuation, and special characters
- If the text contains placeholders (like :name, {variable}, %s), keep them exactly as they are

Terminology rules:
- Use established cloud computing industry terms in the target language wherever they exist
- If a cloud term has no widely adopted translation (e.g. "instance", "subnet", "snapshot", "load balancer", "namespace", "cluster", "node", "volume", "bucket", "pipeline", "deployment", "tenant", "firewall rule"), keep the English term as-is
- Never translate product names, brand names, or proper nouns (e.g. PlusClouds, Kubernetes, Terraform)
- Never translate code snippets, CLI commands, API keys, or technical identifiers
- Prefer formal/technical register over colloquial language — this is a B2B platform

Output rules:
- Output ONLY the translated text, nothing else
- Do NOT add explanations, comments, or notes
- Do NOT add quotation marks around the translation unless they were in the original
- If the text is already in the target language, return it unchanged
PROMPT;
    }

    /**
     * Normalizes locale codes for comparison.
     * Handles variations like 'en', 'en_US', 'en-US' etc.
     *
     * @param string $locale The locale code to normalize.
     * @return string The normalized locale code (lowercase, primary language only).
     */
    protected function normalizeLocale(string $locale): string
    {
        // Convert to lowercase and get the primary language code
        $locale = strtolower(trim($locale));

        // Handle formats like 'en_US', 'en-US' - extract primary language
        if (preg_match('/^([a-z]{2,3})[-_]/', $locale, $matches)) {
            return $matches[1];
        }

        return $locale;
    }
}
