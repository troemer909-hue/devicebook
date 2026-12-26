<?php

namespace App\Ai;

/** Anbieter-Adapter der KI-Übersetzung (DB-095). Er erhält ausschließlich den zu übersetzenden Text und die Sprachen, sonst nichts. */
interface TranslationProvider
{
    /** @throws TranslationFailed bei Zeitüberschreitung, Fehlern des Anbieters oder fehlender Konfiguration */
    public function translate(string $text, string $from, string $to): string;

    public function name(): string;

    public function model(): string;
}
