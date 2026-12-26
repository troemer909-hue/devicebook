<?php

namespace App\Reports;

/**
 * Eingabe der PDF-Engine: ein reines, fertig gebautes Dokument (Texte, Tabellen). Eingegebene Inhalte stehen unverändert darin, Systemtexte sind
 * bereits in der gewählten Sprache. Das Dokument bestimmt das PDF vollständig, auch den Erzeugungszeitpunkt (`generatedAt`):
 * gleiche Eingabe ergibt dasselbe Protokoll.
 *
 * Abschnitt: ['heading' => string, 'rows' => list<array{0: string, 1: string}>] (Beschriftung/Wert) und/oder
 *            ['table' => ['columns' => list<string>, 'rows' => list<list<string>>]].
 */
final class ReportDocument
{
    /**
     * @param  list<array{0: string, 1: string}>  $facts  Kopfdaten (Beschriftung, Wert)
     * @param  list<array<string, mixed>>  $sections
     */
    public function __construct(
        public readonly string $type,
        public readonly string $locale,
        public readonly string $title,
        public readonly string $generatedAt, // ISO 8601, vom Gegenstand abgeleitet (z. B. Abschlusszeitpunkt), nie „jetzt“
        public readonly array $facts = [],
        public readonly array $sections = [],
        public readonly ?string $footer = null,
        public readonly ?string $filename = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['type' => $this->type, 'locale' => $this->locale, 'title' => $this->title, 'generated_at' => $this->generatedAt, 'facts' => $this->facts, 'sections' => $this->sections, 'footer' => $this->footer];
    }

    /** Prüfsumme der Eingabe (kanonisch: feste Schlüsselreihenfolge, unveränderte Unicode-Zeichen). */
    public function hash(): string
    {
        return hash('sha256', (string) json_encode($this->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }
}
