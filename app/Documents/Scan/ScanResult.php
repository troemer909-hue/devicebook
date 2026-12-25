<?php

namespace App\Documents\Scan;

/** Ergebnis eines Scans: clean, infected (mit Signaturname) oder error (Scanner nicht erreichbar o. Ä.). */
final class ScanResult
{
    private function __construct(public readonly string $status, public readonly ?string $detail = null) {}

    public static function clean(): self
    {
        return new self('clean');
    }

    public static function infected(string $signature): self
    {
        return new self('infected', mb_substr($signature, 0, 200));
    }

    public static function error(string $reason): self
    {
        return new self('error', mb_substr($reason, 0, 200));
    }
}
