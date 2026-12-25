<?php

namespace App\Deadlines;

use InvalidArgumentException;

/** Die für die Berechnung nötigen Angaben einer freigegebenen Regelversion (ohne Laravel-Abhängigkeit). */
final class RuleSpec
{
    public function __construct(
        public readonly string $intervalType, // time | counter | whichever_first
        public readonly ?int $timeValue = null,
        public readonly ?string $timeUnit = null, // days | months | years
        public readonly ?float $counterInterval = null,
        public readonly string $reference = 'last_done', // last_done | fixed_grid | commissioning
        public readonly ?int $toleranceValue = null,
        public readonly ?string $toleranceUnit = null, // days | months
        public readonly int $warnDays = 30,
        public readonly ?float $warnCounter = null,
    ) {
        if (! in_array($intervalType, ['time', 'counter', 'whichever_first'], true)) {
            throw new InvalidArgumentException("Unbekannte Intervallart: $intervalType");
        }
        if (! in_array($reference, ['last_done', 'fixed_grid', 'commissioning'], true)) {
            throw new InvalidArgumentException("Unbekanntes Bezugsdatum: $reference");
        }
    }

    public function usesTime(): bool
    {
        return $this->intervalType !== 'counter';
    }

    public function usesCounter(): bool
    {
        return $this->intervalType !== 'time';
    }

    /** @param  array<string, mixed>  $a  Felder wie in der API-Ausgabe einer Regelversion */
    public static function fromArray(array $a): self
    {
        return new self(
            (string) $a['interval_type'],
            isset($a['time_value']) ? (int) $a['time_value'] : null,
            $a['time_unit'] ?? null,
            isset($a['counter_interval']) ? (float) $a['counter_interval'] : null,
            (string) ($a['reference'] ?? 'last_done'),
            isset($a['tolerance_value']) ? (int) $a['tolerance_value'] : null,
            $a['tolerance_unit'] ?? null,
            (int) ($a['warn_days'] ?? 30),
            isset($a['warn_counter']) ? (float) $a['warn_counter'] : null,
        );
    }
}
