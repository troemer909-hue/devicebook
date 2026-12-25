<?php

namespace App\Exports;

use App\Enums\Visibility;
use App\Models\FieldDefinition;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Welche dynamischen Felder einer Typversion der Benutzer sehen darf: ohne die Berechtigung content.view_internal nur Felder mit der
 * Sichtbarkeit „für Kunde sichtbar“. Wert- und Spaltenausgaben (Geräteliste, Export) und die Suche über Feldwerte filtern über diese Regel,
 * damit interne Werte nie zu Kunden gelangen.
 */
class VisibleFieldKeys
{
    /** @var array<string, array<string, FieldDefinition>> */
    private static array $memo = [];

    /** Begrenzt eine Abfrage auf Felddefinitionen, die der Benutzer sehen darf. */
    public static function restrict(Builder $query, ?User $user): Builder
    {
        return $user?->hasPermission('content.view_internal') ? $query : $query->where('visibility', Visibility::CustomerVisible->value);
    }

    /** @return array<string, FieldDefinition> Schlüssel => Definition */
    public static function forVersion(?User $user, string $versionId): array
    {
        $key = ($user?->id ?? 'none').'|'.($user?->hasPermission('content.view_internal') ? 'i' : 'c').'|'.$versionId;

        return self::$memo[$key] ??= self::restrict(FieldDefinition::query()->where('device_type_version_id', $versionId), $user)->get()->keyBy('key')->all();
    }

    /** Für Tests und lange laufende Prozesse. */
    public static function flush(): void
    {
        self::$memo = [];
    }

    /**
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>
     */
    public static function filter(?User $user, string $versionId, ?array $values): array
    {
        return array_intersect_key($values ?? [], self::forVersion($user, $versionId));
    }
}
