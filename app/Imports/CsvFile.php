<?php

namespace App\Imports;

use RuntimeException;

/**
 * Liest CSV-Dateien aus Excel und Fachprogrammen: erkennt die Zeichenkodierung (UTF-8 mit/ohne BOM, sonst Windows-1252) und das
 * Trennzeichen (; , Tabulator |). Zeilen werden gestreamt, die Datei wird nicht komplett in Datenstrukturen gehalten.
 */
class CsvFile
{
    private const DELIMITERS = [';', ',', "\t", '|'];

    /** @return array{content: string, encoding: string, delimiter: string} Inhalt als UTF-8 */
    public static function normalize(string $raw): array
    {
        $encoding = 'UTF-8';
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        } elseif (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
            $encoding = 'Windows-1252';
        }
        $raw = str_replace("\r\n", "\n", $raw);
        $raw = str_replace("\r", "\n", $raw);

        return ['content' => $raw, 'encoding' => $encoding, 'delimiter' => self::detectDelimiter($raw)];
    }

    public static function detectDelimiter(string $content): string
    {
        $line = '';
        foreach (explode("\n", $content, 6) as $candidate) {
            if (trim($candidate) !== '') {
                $line = $candidate;
                break;
            }
        }
        $best = ';';
        $max = 0;
        foreach (self::DELIMITERS as $d) {
            $n = 0;
            $quoted = false;
            foreach (str_split($line) as $ch) {
                if ($ch === '"') {
                    $quoted = ! $quoted;
                } elseif ($ch === $d && ! $quoted) {
                    $n++;
                }
            }
            if ($n > $max) {
                $max = $n;
                $best = $d;
            }
        }

        return $best;
    }

    /** @return \Generator<int, array{line: int, cells: string[]}> Datenzeilen (ohne Kopf, ohne Leerzeilen) mit Zeilennummer der Datei */
    public static function rows(string $absolutePath, string $delimiter): \Generator
    {
        $h = fopen($absolutePath, 'rb') ?: throw new RuntimeException('Datei nicht lesbar');
        try {
            $line = 0;
            $header = true;
            while (($cells = fgetcsv($h, 0, $delimiter, '"', '')) !== false) {
                $line++;
                if ($cells === [null] || (count($cells) === 1 && trim((string) $cells[0]) === '')) {
                    continue; // Leerzeile
                }
                if ($header) {
                    $header = false;

                    continue;
                }
                yield ['line' => $line, 'cells' => array_map(fn ($c) => trim((string) $c), $cells)];
            }
        } finally {
            fclose($h);
        }
    }

    /** @return string[]|null Kopfzeile */
    public static function header(string $absolutePath, string $delimiter): ?array
    {
        $h = fopen($absolutePath, 'rb') ?: throw new RuntimeException('Datei nicht lesbar');
        try {
            while (($cells = fgetcsv($h, 0, $delimiter, '"', '')) !== false) {
                if ($cells === [null] || (count($cells) === 1 && trim((string) $cells[0]) === '')) {
                    continue;
                }

                return array_map(fn ($c) => trim((string) $c), $cells);
            }
        } finally {
            fclose($h);
        }

        return null;
    }
}
