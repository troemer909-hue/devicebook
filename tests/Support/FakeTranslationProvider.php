<?php

namespace Tests\Support;

use App\Ai\TranslationFailed;
use App\Ai\TranslationProvider;

/** Test-Adapter: hält jeden Aufruf fest (zum Prüfen, was den Anbieter erreicht) und kann Fehler auslösen. */
class FakeTranslationProvider implements TranslationProvider
{
    /** @var array<int, array{text: string, from: string, to: string}> */
    public array $calls = [];

    public bool $fail = false;

    public function name(): string
    {
        return 'fake';
    }

    public function model(): string
    {
        return 'fake-1';
    }

    public function translate(string $text, string $from, string $to): string
    {
        $this->calls[] = ['text' => $text, 'from' => $from, 'to' => $to];
        if ($this->fail) {
            throw new TranslationFailed('timeout');
        }

        return '['.$to.'] '.$text;
    }
}
