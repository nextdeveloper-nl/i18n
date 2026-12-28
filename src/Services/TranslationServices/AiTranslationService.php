<?php

namespace NextDeveloper\I18n\Services\TranslationServices;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Support\Facades\Log;

/**
 * Translates text with the PlusClouds AI service (leo4.ai-assistance-v2) through its
 * intelligences/commons/text-prompt helper, which answers the model output as {"text": "..."}.
 *
 * With i18n.services.ai.account set, calls go to the service-to-service /internal/ route with
 * an envelope (key = the AI service's internal key) and are billed to that account. Without
 * it, the key is an IAM token billed to its own account.
 *
 * Replaces the LiteLLM translator: the LiteLLM proxy is retired.
 */
class AiTranslationService
{
    protected Client $client;

    /**
     * @throws \Exception If the AI service is not configured.
     */
    public function __construct(?Client $client = null)
    {
        if (!config('i18n.services.ai.url') || !config('i18n.services.ai.key')) {
            throw new \Exception('AI translation service is not configured properly (i18n.services.ai.url / key).');
        }

        $this->client = $client ?? new Client([
            'base_uri'        => rtrim(config('i18n.services.ai.url'), '/') . '/',
            'timeout'         => (int) config('i18n.services.ai.timeout', 120),
            'connect_timeout' => (int) config('i18n.services.ai.connect_timeout', 10),
            'headers'         => [
                'Authorization' => 'Bearer ' . config('i18n.services.ai.key'),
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
     * @throws GuzzleException If the AI service fails or answers no text.
     */
    public function translate(string $text, string $targetLocale, ?string $sourceLocale = null): string
    {
        if ($sourceLocale !== null && $this->normalizeLocale($sourceLocale) === $this->normalizeLocale($targetLocale)) {
            return $text;
        }

        $account = config('i18n.services.ai.account');

        $payload = [
            'prompt'  => $this->buildTranslationPrompt($targetLocale, $sourceLocale),
            'content' => $text,
        ];

        if ($model = config('i18n.services.ai.model')) {
            $payload['model'] = $model;
        }

        if ($account) {
            $payload['envelope'] = ['account' => $account];
        }

        $path = ($account ? 'internal/' : '') . ltrim(config('i18n.services.ai.helper', 'intelligences/commons/text-prompt'), '/');

        try {
            $response = $this->client->post($path, ['json' => $payload]);
        } catch (GuzzleException $e) {
            Log::error('[i18n.AiTranslationService] AI service request failed: ' . $e->getMessage());

            throw $e;
        }

        $result = json_decode($response->getBody()->getContents(), true);
        $translation = is_array($result) && is_string($result['text'] ?? null) ? trim($result['text']) : '';

        if ($translation === '') {
            Log::error('[i18n.AiTranslationService] AI service answered no translation.');

            throw new TransferException('AI service answered no translation.');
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
