<?php

namespace App\Exports;

use App\Models\Device;
use App\Models\FieldDefinition;
use App\Models\User;

/** Spalten des Geräte-Exports: feste Spalten und dynamische Felder (`field:<schlüssel>`), soweit der Benutzer sie sehen darf. */
class DeviceColumns
{
    public const CORE = [
        'name', 'serial_number', 'inventory_number', 'organization', 'site', 'device_type', 'manufacturer', 'model', 'operating_status',
        'purchased_on', 'commissioned_on', 'decommissioned_on', 'incomplete', 'id',
    ];

    /** @return string[] gültige Spaltenschlüssel für diesen Benutzer (dynamische Felder über den Sichtbarkeitsfilter) */
    public static function available(User $user): array
    {
        $keys = VisibleFieldKeys::restrict(FieldDefinition::query()->select('key')->distinct(), $user)->orderBy('key')->pluck('key')->all();

        return [...self::CORE, ...array_map(fn ($k) => 'field:'.$k, $keys)];
    }

    /** @return array<string, string> Schlüssel => Überschrift (in der aktuellen Sprache) */
    public static function headers(array $columns): array
    {
        $labels = [];
        foreach ($columns as $c) {
            $labels[$c] = str_starts_with($c, 'field:')
                ? (string) (FieldDefinition::query()->where('key', substr($c, 6))->orderByDesc('created_at')->value('label') ?? substr($c, 6))
                : __('exports.columns.'.$c);
        }

        return $labels;
    }

    /** Wert eines Geräts für eine Spalte (Text). */
    public static function value(Device $d, string $column, ?User $user): string
    {
        if (str_starts_with($column, 'field:')) {
            $def = VisibleFieldKeys::forVersion($user, $d->device_type_version_id)[substr($column, 6)] ?? null;
            $raw = $def === null ? null : ($d->field_values[$def->key] ?? null);

            return $def === null || $raw === null ? '' : self::fieldValue($def, $raw);
        }

        if ($column === 'operating_status') {
            return __('exports.status.'.$d->operating_status->value);
        }

        return match ($column) {
            'id' => $d->id, 'name' => $d->name, 'serial_number' => (string) $d->serial_number, 'inventory_number' => (string) $d->inventory_number,
            'organization' => (string) $d->organization?->name, 'site' => (string) $d->site?->name, 'device_type' => (string) $d->type?->name,
            'manufacturer' => (string) $d->manufacturer?->name, 'model' => (string) $d->model?->name,
            'purchased_on' => (string) $d->purchased_on?->toDateString(), 'commissioned_on' => (string) $d->commissioned_on?->toDateString(),
            'decommissioned_on' => (string) $d->decommissioned_on?->toDateString(), 'incomplete' => __($d->incomplete ? 'exports.yes' : 'exports.no'),
            default => '',
        };
    }

    private static function fieldValue(FieldDefinition $def, mixed $raw): string
    {
        $label = fn ($v) => (string) (collect($def->options ?? [])->firstWhere('value', $v)['label'] ?? $v);

        return match (true) {
            is_bool($raw) => __($raw ? 'exports.yes' : 'exports.no'),
            is_array($raw) => implode(', ', array_map($label, $raw)),
            $def->type->value === 'select' => $label($raw),
            default => (string) $raw,
        };
    }
}
