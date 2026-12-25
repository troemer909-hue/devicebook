<?php

namespace App\Deadlines;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Berechnet nächste Fälligkeit und Fristenstatus aus Regel und Ereignissen (Konzept 6.3, 7.4). Reine Funktion: keine Datenbank, kein Framework,
 * keine Seiteneffekte. Gerechnet wird mit Kalenderdaten; die Zeitzone des Standorts bestimmt nur, welcher Tag „heute“ ist. Sommer- und
 * Winterzeit können dadurch keine Frist verschieben.
 *
 * Monatsrechnung: Der Tag wird auf das Monatsende begrenzt (31.01. + 1 Monat = 28./29.02.; 29.02. + 1 Jahr = 28.02.).
 * Ein Fälligkeitstag selbst ist noch nicht überfällig; überfällig ist die Frist erst am Tag nach Fälligkeit plus Toleranz.
 */
final class DeadlineCalculator
{
    public function calculate(?RuleSpec $rule, DeadlineInput $in): DeadlineResult
    {
        if ($rule === null) {
            return new DeadlineResult(DeadlineStatus::NotAssessable, reason: 'no_rule');
        }
        $parts = [];
        if ($rule->usesTime()) {
            $parts[] = $this->time($rule, $in);
        }
        if ($rule->usesCounter()) {
            $parts[] = $this->counter($rule, $in);
        }

        return $this->combine($parts);
    }

    /** Nächste Fälligkeit als Datum (ohne Toleranz) oder null, wenn nicht bestimmbar. */
    public function nextDueDate(RuleSpec $rule, DeadlineInput $in): ?string
    {
        return $rule->usesTime() ? $this->time($rule, $in)->dueDate : null;
    }

    /** Das Datum, ab dem die Frist überfällig wird, oder null. */
    private function time(RuleSpec $rule, DeadlineInput $in): DeadlineResult
    {
        $base = $this->baseDate($rule, $in);
        if ($base === null || ! $rule->timeValue || ! $rule->timeUnit) {
            return new DeadlineResult(DeadlineStatus::NotAssessable, driver: 'time', reason: 'no_reference_date');
        }
        $due = $this->add($base, $rule->timeValue, $rule->timeUnit);
        $overdueFrom = $this->add($due, (int) $rule->toleranceValue, $rule->toleranceValue ? (string) $rule->toleranceUnit : 'days');
        $today = $this->today($in);
        $remaining = $this->daysBetween($today, $due);

        if ($today > $overdueFrom) {
            $status = DeadlineStatus::Overdue;
        } elseif ($today >= $this->add($due, -$rule->warnDays, 'days')) {
            $status = DeadlineStatus::Soon;
        } else {
            $status = DeadlineStatus::Ok;
        }

        return new DeadlineResult($status, $due, $remaining, driver: 'time', overdueFrom: $this->add($overdueFrom, 1, 'days'));
    }

    private function counter(RuleSpec $rule, DeadlineInput $in): DeadlineResult
    {
        $baseline = $rule->reference === 'commissioning' ? $in->commissioningCounter : ($in->lastDoneCounter ?? $in->commissioningCounter);
        if ($baseline === null || ! $rule->counterInterval) {
            return new DeadlineResult(DeadlineStatus::NotAssessable, driver: 'counter', reason: 'no_baseline_counter');
        }
        $due = $baseline + $rule->counterInterval;
        if ($in->currentCounter === null) {
            return new DeadlineResult(DeadlineStatus::NotAssessable, dueCounter: $due, driver: 'counter', reason: 'no_current_counter');
        }
        $remaining = $due - $in->currentCounter;
        if ($remaining < 0) {
            $status = DeadlineStatus::Overdue;
        } elseif ($remaining <= (float) $rule->warnCounter) {
            $status = DeadlineStatus::Soon;
        } else {
            $status = DeadlineStatus::Ok;
        }

        return new DeadlineResult($status, dueCounter: $due, counterRemaining: $remaining, driver: 'counter');
    }

    /**
     * „Was zuerst eintritt“: Der schlechteste bewertbare Teil bestimmt den Status. Ist ein Teil nicht bewertbar und der andere nicht
     * überfällig, bleibt die Frist insgesamt nicht bewertbar (z. B. fehlender Zählerstand).
     *
     * @param  list<DeadlineResult>  $parts
     */
    private function combine(array $parts): DeadlineResult
    {
        if (count($parts) === 1) {
            return $parts[0];
        }
        $assessable = array_values(array_filter($parts, fn (DeadlineResult $p) => $p->status !== DeadlineStatus::NotAssessable));
        usort($assessable, fn (DeadlineResult $a, DeadlineResult $b) => $b->status->severity() <=> $a->status->severity());
        $worst = $assessable[0] ?? null;
        $time = $parts[0];
        $counter = $parts[1];
        if ($worst === null || ($worst->status !== DeadlineStatus::Overdue && count($assessable) < count($parts))) {
            $missing = $time->status === DeadlineStatus::NotAssessable ? $time : $counter;

            return new DeadlineResult(DeadlineStatus::NotAssessable, $time->dueDate, $time->daysRemaining, $counter->dueCounter, $counter->counterRemaining, $missing->driver, $missing->reason, $time->overdueFrom);
        }

        return new DeadlineResult($worst->status, $time->dueDate, $time->daysRemaining, $counter->dueCounter, $counter->counterRemaining, $worst->driver, null, $time->overdueFrom);
    }

    private function baseDate(RuleSpec $rule, DeadlineInput $in): ?string
    {
        return match ($rule->reference) {
            'commissioning' => $in->commissioningDate,
            'fixed_grid' => $in->gridAnchorDate ?? $in->lastDoneDate ?? $in->commissioningDate,
            default => $in->lastDoneDate ?? $in->commissioningDate,
        };
    }

    private function today(DeadlineInput $in): string
    {
        return $in->now->setTimezone(new DateTimeZone($in->timezone))->format('Y-m-d');
    }

    private function daysBetween(string $from, string $to): int
    {
        return (int) (new DateTimeImmutable($from, new DateTimeZone('UTC')))->diff(new DateTimeImmutable($to, new DateTimeZone('UTC')))->format('%r%a');
    }

    /** Kalenderrechnung mit Monatsende-Begrenzung. */
    private function add(string $date, int $n, string $unit): string
    {
        [$y, $m, $d] = array_map('intval', explode('-', $date));
        if ($unit === 'days') {
            return (new DateTimeImmutable($date, new DateTimeZone('UTC')))->modify(sprintf('%+d days', $n))->format('Y-m-d');
        }
        $months = $unit === 'years' ? $n * 12 : $n;
        $total = $y * 12 + ($m - 1) + $months;
        $ny = intdiv($total, 12);
        $nm = $total % 12 + 1;
        $dim = (int) (new DateTimeImmutable(sprintf('%04d-%02d-01', $ny, $nm), new DateTimeZone('UTC')))->format('t');

        return sprintf('%04d-%02d-%02d', $ny, $nm, min($d, $dim));
    }
}
