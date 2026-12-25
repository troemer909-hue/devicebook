<?php

namespace App\Imports;

use App\Catalog\FieldValidator;
use App\Enums\FieldType;
use App\Enums\ReleaseStatus;
use App\Models\DeviceType;
use App\Models\DeviceTypeVersion;
use App\Models\FieldDefinition;

/** Zielfelder eines Imports: feste Stammdaten plus die Felder der neuesten freigegebenen Typversion. */
class ImportTargets
{
    public const CORE = ['name', 'serial_number', 'inventory_number', 'purchased_on', 'commissioned_on', 'site'];

    /** Schreibweisen aus Fachprogrammen für die Spaltenerkennung (normalisiert: Kleinbuchstaben, nur Buchstaben und Ziffern). */
    private const SYNONYMS = [
        'name' => ['name', 'bezeichnung', 'geraet', 'gerat', 'geraetename', 'device', 'devicename', 'ad'],
        'serial_number' => ['seriennummer', 'serialnumber', 'serial', 'sn', 'serienr', 'serialno', 'seriyanumarasi'],
        'inventory_number' => ['inventarnummer', 'inventarnr', 'inventory', 'inventorynumber', 'invnr', 'envanternumarasi'],
        'purchased_on' => ['kaufdatum', 'anschaffung', 'anschaffungsdatum', 'purchased', 'purchaseddate', 'purchasedate'],
        'commissioned_on' => ['inbetriebnahme', 'inbetriebnahmedatum', 'commissioned', 'commissioneddate'],
        'site' => ['standort', 'site', 'location', 'ort'],
    ];

    public static function version(DeviceType $type): ?DeviceTypeVersion
    {
        return DeviceTypeVersion::query()->where('device_type_id', $type->id)->where('status', ReleaseStatus::Approved)->orderByDesc('version')->first();
    }

    /** @return FieldDefinition[] importierbare Felder (ohne Datei, Bild, Verknüpfung) */
    public static function fields(DeviceTypeVersion $version): array
    {
        return array_values(array_filter(app(FieldValidator::class)->fields($version), fn (FieldDefinition $f) => ! in_array($f->type, [FieldType::File, FieldType::Image, FieldType::Link], true)));
    }

    /** @return string[] gültige Zielschlüssel */
    public static function keys(DeviceTypeVersion $version): array
    {
        return [...self::CORE, ...array_map(fn (FieldDefinition $f) => 'field:'.$f->key, self::fields($version))];
    }

    /**
     * Vorschlag: Spalten, deren Name einem Ziel entspricht (Schlüssel, Bezeichnung oder bekanntes Synonym).
     *
     * @param  string[]  $columns
     * @return array<string, string> Ziel => Spalte
     */
    public static function suggest(DeviceTypeVersion $version, array $columns): array
    {
        $byNorm = [];
        foreach ($columns as $c) {
            $byNorm[self::norm($c)] ??= $c;
        }
        $mapping = [];
        foreach (self::CORE as $target) {
            foreach (self::SYNONYMS[$target] as $syn) {
                if (isset($byNorm[$syn])) {
                    $mapping[$target] = $byNorm[$syn];
                    break;
                }
            }
        }
        foreach (self::fields($version) as $f) {
            foreach ([self::norm($f->key), self::norm($f->label)] as $n) {
                if ($n !== '' && isset($byNorm[$n]) && ! in_array($byNorm[$n], $mapping, true)) {
                    $mapping['field:'.$f->key] = $byNorm[$n];
                    break;
                }
            }
        }

        return $mapping;
    }

    public static function norm(string $s): string
    {
        $s = mb_strtolower($s);
        $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);

        return (string) preg_replace('/[^a-z0-9]+/u', '', $s);
    }
}
