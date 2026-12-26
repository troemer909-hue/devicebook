<?php

namespace App\Service;

/**
 * Statusautomat der Serviceanfrage (Konzept 12.2) als reine Tabelle, ohne Framework und Datenbank.
 * Akteursklassen: `customer` (Kundenbenutzer, ohne interne Sicht), `tech` (Techniker, Recht service.work), `leader` (Serviceleitung, Recht service.manage).
 */
final class ServiceWorkflow
{
    private const SERVICE = ['tech', 'leader'];

    private const ALL = ['customer', 'tech', 'leader'];

    /** @var array<string, array<string, list<string>>> Von → Nach → erlaubte Akteursklassen */
    public const TRANSITIONS = [
        'new' => ['in_progress' => self::SERVICE, 'query' => self::SERVICE, 'cancelled' => self::ALL],
        'query' => ['in_progress' => self::ALL, 'cancelled' => self::ALL],
        'in_progress' => ['scheduled' => self::SERVICE, 'query' => self::SERVICE, 'awaiting_parts' => self::SERVICE, 'cancelled' => self::SERVICE],
        'scheduled' => ['in_work' => self::SERVICE, 'in_progress' => self::SERVICE, 'cancelled' => self::SERVICE],
        'in_work' => ['awaiting_parts' => self::SERVICE, 'review' => self::SERVICE],
        'awaiting_parts' => ['in_work' => self::SERVICE, 'in_progress' => self::SERVICE],
        'review' => ['completed' => ['leader'], 'in_work' => ['leader']],
        'completed' => [],
        'cancelled' => [],
    ];

    /** Übergänge, die eine Begründung brauchen: Stornierung und Rückgabe aus der Abschlussprüfung. */
    public static function needsReason(string $from, string $to): bool
    {
        return $to === 'cancelled' || ($from === 'review' && $to === 'in_work');
    }

    /**
     * @param  list<string>  $actors
     */
    public static function allowed(string $from, string $to, array $actors): bool
    {
        return array_intersect(self::TRANSITIONS[$from][$to] ?? [], $actors) !== [];
    }

    /**
     * @param  list<string>  $actors
     * @return list<string>
     */
    public static function targets(string $from, array $actors): array
    {
        return array_values(array_filter(array_keys(self::TRANSITIONS[$from] ?? []), fn (string $to) => self::allowed($from, $to, $actors)));
    }
}
