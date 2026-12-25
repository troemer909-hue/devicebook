<?php

namespace Tests\Support;

use App\Catalog\Migration\DeviceRecord;
use App\Catalog\Migration\DeviceValueStore;

/** Geräte im Speicher für Tests der Typmigration (bis die Geräteakte existiert). */
class ArrayDeviceStore implements DeviceValueStore
{
    /** @var array<string, array{version: string, values: array<string, mixed>, incomplete: bool}> */
    private array $devices = [];

    public function add(DeviceRecord $d): void
    {
        $this->devices[$d->id] = ['version' => $d->typeVersionId, 'values' => $d->values, 'incomplete' => false];
    }

    public function devicesToMigrate(string $deviceTypeId, string $targetVersionId, ?array $ids): iterable
    {
        foreach ($this->devices as $id => $d) {
            if ($d['version'] !== $targetVersionId && ($ids === null || in_array($id, $ids, true))) {
                yield new DeviceRecord($id, $d['version'], $d['values']);
            }
        }
    }

    public function saveMigrated(string $deviceId, string $targetVersionId, array $values, bool $incomplete): void
    {
        $this->devices[$deviceId] = ['version' => $targetVersionId, 'values' => $values, 'incomplete' => $incomplete];
    }

    /** @return array<string, array{version: string, values: array<string, mixed>, incomplete: bool}> */
    public function snapshot(): array
    {
        return $this->devices;
    }
}
