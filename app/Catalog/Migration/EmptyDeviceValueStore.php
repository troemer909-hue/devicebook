<?php

namespace App\Catalog\Migration;

/** Platzhalter bis zur Geräteakte: kein Gerät vorhanden. */
class EmptyDeviceValueStore implements DeviceValueStore
{
    public function devicesToMigrate(string $deviceTypeId, string $targetVersionId, ?array $ids): iterable
    {
        return [];
    }

    public function saveMigrated(string $deviceId, string $targetVersionId, array $values, bool $incomplete): void {}
}
