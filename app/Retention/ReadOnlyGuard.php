<?php

namespace App\Retention;

use App\Models\Organization;

/** Auslaufphase (DB-101): Ein Kunde mit gemeldetem Vertragsende ist schreibgeschützt (Lesen und Export bleiben). Ergebnis wird kurz zwischengespeichert. */
class ReadOnlyGuard
{
    private const TTL_SECONDS = 30;

    /** @var array<string, array{0: bool, 1: int}> */
    private static array $memo = [];

    public static function ended(?string $organizationId): bool
    {
        if ($organizationId === null) {
            return false;
        }
        $hit = self::$memo[$organizationId] ?? null;
        if ($hit !== null && $hit[1] > time()) {
            return $hit[0];
        }
        $ended = Organization::query()->whereKey($organizationId)->whereNotNull('ended_at')->exists();
        self::$memo[$organizationId] = [$ended, time() + self::TTL_SECONDS];

        return $ended;
    }

    public static function forget(): void
    {
        self::$memo = [];
    }
}
