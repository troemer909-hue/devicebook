<?php

namespace App\Catalog\Migration;

use App\Catalog\FieldValueIndexer;
use App\Models\Device;
use App\Models\DeviceTypeVersion;

/** Gerätewerte für die Typmigration (DB-044) aus der Geräteakte; mandantengebunden über die Basisschicht. */
class EloquentDeviceValueStore implements DeviceValueStore
{
    public function __construct(private readonly FieldValueIndexer $indexer) {}

    public function devicesToMigrate(string $deviceTypeId, string $targetVersionId, ?array $ids): iterable
    {
        $query = Device::query()->where('device_type_id', $deviceTypeId)->where('device_type_version_id', '!=', $targetVersionId)
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('id');
        foreach ($query->lazyById(200) as $device) {
            yield new DeviceRecord($device->id, $device->device_type_version_id, $device->field_values ?? []);
        }
    }

    public function saveMigrated(string $deviceId, string $targetVersionId, array $values, bool $incomplete): void
    {
        $device = Device::query()->findOrFail($deviceId);
        $version = DeviceTypeVersion::query()->findOrFail($targetVersionId);
        $device->update(['device_type_version_id' => $version->id, 'field_values' => $values ?: null, 'incomplete' => $incomplete]);
        $this->indexer->sync($device->id, $device->tenant_id, $version, $values);
    }
}
