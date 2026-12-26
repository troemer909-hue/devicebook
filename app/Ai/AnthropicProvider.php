<?php

namespace App\Ai;

use Illuminate\Support\Facades\Http;
use Throwable;

/** Anthropic (Claude) über die Messages-API. Schlüssel und Modell nur aus der Konfiguration (Umgebung). */
class AnthropicProvider implements TranslationProvider
{
    private const NAMES = ['de' => 'German', 'en' => 'English', 'ru' => 'Russian', 'tr' => 'Turkish'];

    public function name(): string
    {
        return 'anthropic';
    }

    public function model(): string
    {
        return (string) config('ai.anthropic.model');
    }

    public function translate(string $text, string $from, string $to): string
    {
        $key = config('ai.anthropic.key');
        if (! is_string($key) || $key === '') {
            throw new TranslationFailed('not_configured');
        }
        try {
            $response = Http::timeout((int) config('ai.anthropic.timeout'))->withHeaders(['x-api-key' => $key, 'anthropic-version' => (string) config('ai.anthropic.version')])->acceptJson()->post((string) config('ai.anthropic.url'), [
                'model' => $this->model(), 'max_tokens' => 4096,
                'system' => 'You are a translation engine for technical service texts about medical and technical devices. Translate the user message from '.(self::NAMES[$from] ?? $from).' to '.(self::NAMES[$to] ?? $to).'. Keep numbers, units, product names and identifiers unchanged. Output only the translation, without comments.',
                'messages' => [['role' => 'user', 'content' => $text]],
            ]);
        } catch (Throwable $e) {
            throw new TranslationFailed('unreachable', 0, $e);
        }
        if (! $response->successful()) {
            throw new TranslationFailed('http_'.$response->status());
        }
        $out = trim((string) data_get($response->json(), 'content.0.text', ''));
        if ($out === '') {
            throw new TranslationFailed('empty');
        }

        return $out;
    }
}
