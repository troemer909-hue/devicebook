<?php

namespace App\Enums;

/** Feldtypen des Gerätetyp-Designers (Konzept 6.2). */
enum FieldType: string
{
    case Text = 'text';
    case Integer = 'integer';
    case Decimal = 'decimal';
    case Date = 'date';
    case Select = 'select';
    case Multiselect = 'multiselect';
    case Boolean = 'boolean';
    case File = 'file';
    case Image = 'image';
    case Link = 'link';

    public function hasOptions(): bool
    {
        return $this === self::Select || $this === self::Multiselect;
    }

    public function isNumeric(): bool
    {
        return $this === self::Integer || $this === self::Decimal;
    }

    /** Spalte der Index-Tabelle (ADR 0001), in der der Wert steht. */
    public function indexColumn(): string
    {
        return match (true) {
            $this->isNumeric(), $this === self::Boolean => 'v_num',
            $this === self::Date => 'v_date',
            default => 'v_str',
        };
    }

    /** @return string[] erlaubte Schlüssel in rules je Typ */
    public function ruleKeys(): array
    {
        return match ($this) {
            self::Text => ['min_length', 'max_length'],
            self::Integer => ['min', 'max'],
            self::Decimal => ['min', 'max', 'decimals'],
            self::Date => ['min', 'max'],
            self::Multiselect => ['min_items', 'max_items'],
            default => [],
        };
    }
}
