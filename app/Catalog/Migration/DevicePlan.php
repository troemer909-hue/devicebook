<?php

namespace App\Catalog\Migration;

/** Ergebnis der Planung für ein Gerät. */
final class DevicePlan
{
    /**
     * @param  array<string, mixed>  $values  übernommene, gültige Werte
     * @param  list<array{key: string, label: string, type: string, reason: string, value: mixed, errors: list<string>}>  $archived
     * @param  list<string>  $missingRequired
     */
    public function __construct(
        public readonly string $deviceId,
        public readonly string $fromVersionId,
        public readonly array $values,
        public readonly array $archived,
        public readonly array $missingRequired,
    ) {}

    public function incomplete(): bool
    {
        return $this->missingRequired !== [];
    }
}
