<?php

namespace App\Imports;

use App\Enums\FieldType;
use App\Models\FieldDefinition;
use Carbon\Carbon;

/** Wandelt eine CSV-Zeile anhand der Zuordnung in Geräte-Daten um (deutsche Schreibweisen für Zahlen, Datum und Ja/Nein). */
class RowConverter
{
    /**
     * @param  array<string, string>  $mapping  Ziel => Spaltenname
     * @param  string[]  $columns  Spaltennamen der Datei
     * @param  FieldDefinition[]  $fields  importierbare Felder der Typversion
     * @param  array<string, string>  $sites  kleingeschriebener Standortname => Kennung
     */
    public function __construct(private readonly array $mapping, private readonly array $columns, private readonly array $fields, private readonly array $sites) {}

    /**
     * @param  string[]  $cells
     * @return array{0: array<string, mixed>, 1: string[]} Gerätedaten (ohne Kunde/Typ) und Fehlermeldungen
     */
    public function convert(array $cells): array
    {
        $get = function (string $target) use ($cells): ?string {
            $col = $this->mapping[$target] ?? null;
            $i = $col === null ? false : array_search($col, $this->columns, true);
            $v = $i === false ? null : trim((string) ($cells[$i] ?? ''));

            return $v === '' ? null : $v;
        };
        $errors = [];
        $out = ['name' => $get('name'), 'serial_number' => $get('serial_number'), 'inventory_number' => $get('inventory_number')];
        if ($out['name'] === null) {
            $errors[] = __('imports.name_required');
        }
        foreach (['purchased_on', 'commissioned_on'] as $t) {
            $raw = $get($t);
            $out[$t] = null;
            if ($raw !== null) {
                $date = $this->date($raw);
                $date === null ? $errors[] = __('imports.value_invalid', ['column' => $this->mapping[$t], 'value' => $raw]) : $out[$t] = $date;
            }
        }
        $site = $get('site');
        $out['site_id'] = null;
        if ($site !== null) {
            $id = $this->sites[mb_strtolower($site)] ?? null;
            $id === null ? $errors[] = __('imports.site_unknown', ['value' => $site]) : $out['site_id'] = $id;
        }
        $values = [];
        foreach ($this->fields as $f) {
            $raw = $get('field:'.$f->key);
            if ($raw === null) {
                continue;
            }
            $v = $this->value($f, $raw);
            $v === null ? $errors[] = __('imports.value_invalid', ['column' => $this->mapping['field:'.$f->key], 'value' => $raw]) : $values[$f->key] = $v;
        }
        $out['values'] = $values;

        return [$out, $errors];
    }

    private function value(FieldDefinition $f, string $raw): mixed
    {
        return match ($f->type) {
            FieldType::Text => $raw,
            FieldType::Integer => $this->number($raw) !== null && floor((float) $this->number($raw)) === (float) $this->number($raw) ? (int) $this->number($raw) : null,
            FieldType::Decimal => $this->number($raw),
            FieldType::Date => $this->date($raw),
            FieldType::Boolean => $this->bool($raw),
            FieldType::Select => $this->option($f, $raw),
            FieldType::Multiselect => $this->options($f, $raw),
            default => null,
        };
    }

    public function number(string $raw): int|float|null
    {
        $s = str_replace([' ', "\u{00A0}"], '', $raw);
        if (! preg_match('/^[+-]?[\d.,]+$/', $s)) {
            return null;
        }
        $dot = substr_count($s, '.');
        $comma = substr_count($s, ',');
        if ($dot && $comma) {
            $decimal = strrpos($s, ',') > strrpos($s, '.') ? ',' : '.';
            $s = $decimal === ',' ? str_replace(',', '.', str_replace('.', '', $s)) : str_replace(',', '', $s);
        } elseif ($comma) {
            $s = $comma === 1 ? str_replace(',', '.', $s) : str_replace(',', '', $s);
        } elseif ($dot > 1) {
            $s = str_replace('.', '', $s); // 1.234.567 = Tausendertrennung; ein einzelner Punkt gilt als Dezimalpunkt
        }

        return is_numeric($s) ? $s + 0 : null;
    }

    private function date(string $raw): ?string
    {
        foreach (['Y-m-d', 'd.m.Y', 'd.n.Y', 'j.n.Y', 'd/m/Y'] as $format) {
            try {
                $d = Carbon::createFromFormat('!'.$format, $raw);
            } catch (\Throwable) {
                continue;
            }
            if ($d !== false && $d->format($format) === $raw) {
                return $d->format('Y-m-d');
            }
        }

        return null;
    }

    private function bool(string $raw): ?bool
    {
        return match (mb_strtolower($raw)) {
            'ja', 'j', 'yes', 'y', 'true', '1', 'x', 'wahr', 'evet', 'да' => true,
            'nein', 'n', 'no', 'false', '0', 'falsch', 'hayır', 'hayir', 'нет' => false,
            default => null,
        };
    }

    private function option(FieldDefinition $f, string $raw): ?string
    {
        foreach ($f->options ?? [] as $o) {
            if (mb_strtolower((string) $o['value']) === mb_strtolower($raw) || mb_strtolower((string) ($o['label'] ?? '')) === mb_strtolower($raw)) {
                return (string) $o['value'];
            }
        }

        return null;
    }

    /** @return string[]|null */
    private function options(FieldDefinition $f, string $raw): ?array
    {
        $out = [];
        foreach (preg_split('/\s*[,;|]\s*/', $raw) ?: [] as $part) {
            $v = $this->option($f, $part);
            if ($v === null) {
                return null;
            }
            $out[] = $v;
        }

        return array_values(array_unique($out));
    }
}
