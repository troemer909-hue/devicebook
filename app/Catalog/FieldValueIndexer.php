<?php

namespace App\Catalog;

use App\Enums\FieldType;
use App\Models\DeviceFieldIndex;
use App\Models\DeviceTypeVersion;
use App\Models\FieldDefinition;
use Illuminate\Support\Facades\DB;

/**
 * Index-Zeilen für filter- und durchsuchbare Felder (ADR 0001). Das Gerätemodul (DB-047) ruft sync() nach jedem Speichern der Werte auf.
 * Nicht indizierte Felder erzeugen keine Zeilen; Mehrfachauswahlen erzeugen eine Zeile je Wert.
 */
class FieldValueIndexer
{
    public function __construct(private readonly FieldValidator $validator) {}

    /**
     * @param  array<string, mixed>  $values  bereinigte Werte (FieldValidator::validate)
     * @return array<int, array{field_id: string, v_str: ?string, v_num: ?float, v_date: ?string}>
     */
    public function rowsFor(DeviceTypeVersion $version, array $values): array
    {
        $rows = [];
        foreach ($this->validator->fields($version) as $f) {
            if (! $f->isIndexed() || ! array_key_exists($f->key, $values)) {
                continue;
            }
            foreach ((array) $values[$f->key] as $single) {
                $rows[] = ['field_id' => $f->id, 'v_str' => null, 'v_num' => null, 'v_date' => null, $f->type->indexColumn() => $this->scalar($f, $single)];
            }
        }

        return $rows;
    }

    /** @param  array<string, mixed>  $values */
    public function sync(string $deviceId, string $tenantId, DeviceTypeVersion $version, array $values): void
    {
        DB::transaction(function () use ($deviceId, $tenantId, $version, $values) {
            DeviceFieldIndex::query()->where('device_id', $deviceId)->delete();
            foreach ($this->rowsFor($version, $values) as $row) {
                DeviceFieldIndex::query()->create([...$row, 'device_id' => $deviceId, 'tenant_id' => $tenantId]);
            }
        });
    }

    private function scalar(FieldDefinition $f, mixed $v): string|int|float|null
    {
        return match ($f->type) {
            FieldType::Boolean => $v ? 1 : 0,
            FieldType::Integer, FieldType::Decimal => $v,
            default => mb_substr((string) $v, 0, 191),
        };
    }
}
