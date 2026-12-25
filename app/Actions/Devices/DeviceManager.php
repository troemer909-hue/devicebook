<?php

namespace App\Actions\Devices;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Catalog\FieldValidator;
use App\Catalog\FieldValueIndexer;
use App\Enums\OperatingStatus;
use App\Enums\ReleaseStatus;
use App\Models\Department;
use App\Models\Device;
use App\Models\DeviceAssignment;
use App\Models\DeviceModel;
use App\Models\DeviceStatusEvent;
use App\Models\DeviceType;
use App\Models\DeviceTypeVersion;
use App\Models\ModelRevision;
use App\Models\Organization;
use App\Models\Site;
use App\Models\SiteRoom;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Geräte anlegen, ändern und außer Betrieb nehmen (Konzept 7). Alle Abfragen laufen über die Basisschicht (Mandant, Kunde);
 * Standorte nur im Rahmen dessen, was der Benutzer sehen darf. Ein Gerät referenziert die Typversion und die Modellrevision,
 * mit der es aufgenommen wurde (Konzept 6.1/6.2).
 */
class DeviceManager
{
    public function __construct(private readonly FieldValidator $validator, private readonly FieldValueIndexer $indexer, private readonly AuditLogger $audit) {}

    /** @param  array<string, mixed>  $data */
    public function create(User $user, array $data): Device
    {
        $organization = Organization::query()->find($data['organization_id']) ?? $this->fail('organization_id', 'devices.organization_unknown');
        $type = DeviceType::query()->find($data['device_type_id']) ?? $this->fail('device_type_id', 'devices.type_unknown');
        $version = $this->typeVersion($type, $data['device_type_version_id'] ?? null);
        [$modelId, $revisionId, $manufacturerId] = $this->catalogReferences($type, $data);
        $place = $this->place($user, $organization->id, $data);
        $values = $this->validator->validate($version, (array) ($data['values'] ?? []), false);
        $serial = $data['serial_number'] ?? null;

        return DB::transaction(function () use ($user, $organization, $type, $version, $modelId, $revisionId, $manufacturerId, $place, $values, $serial, $data) {
            $this->assertUnique($manufacturerId, $serial, $data['inventory_number'] ?? null, $organization->id);
            try {
                $device = Device::query()->create([
                    'tenant_id' => $organization->tenant_id, 'organization_id' => $organization->id, ...$place,
                    'device_type_id' => $type->id, 'device_type_version_id' => $version->id, 'device_model_id' => $modelId, 'model_revision_id' => $revisionId, 'manufacturer_id' => $manufacturerId,
                    'name' => $data['name'], 'serial_number' => $serial, 'serial_normalized' => $this->normalize($serial), 'inventory_number' => $data['inventory_number'] ?? null,
                    'purchased_on' => $data['purchased_on'] ?? null, 'commissioned_on' => $data['commissioned_on'] ?? null, 'operating_status' => OperatingStatus::Active,
                    'field_values' => $values ?: null, 'incomplete' => $this->validator->missingRequired($version, $values) !== [],
                    'content_language' => $data['content_language'] ?? null,
                ]);
            } catch (UniqueConstraintViolationException) {
                $this->fail('serial_number', 'devices.duplicate');
            }
            $this->indexer->sync($device->id, $device->tenant_id, $version, $values);
            $this->assign($device, $user);
            DeviceStatusEvent::query()->create([
                'tenant_id' => $device->tenant_id, 'organization_id' => $device->organization_id, 'device_id' => $device->id, 'status' => OperatingStatus::Active,
                'user_id' => $user->id, 'user_name' => $user->name, 'occurred_at' => now(),
            ]);

            return $device->refresh();
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(User $user, Device $device, array $data): Device
    {
        $this->assertEditable($device);
        $changes = array_intersect_key($data, array_flip(['name', 'serial_number', 'inventory_number', 'purchased_on', 'commissioned_on', 'content_language']));
        if (array_key_exists('serial_number', $changes)) {
            $changes['serial_normalized'] = $this->normalize($changes['serial_number']);
        }
        $moves = array_intersect_key($data, array_flip(['site_id', 'room_id', 'department_id']));
        $place = $moves === [] ? null : $this->place($user, $device->organization_id, $moves + ['site_id' => $device->site_id, 'room_id' => $device->room_id, 'department_id' => $device->department_id]);
        $version = $device->typeVersion;
        $values = array_key_exists('values', $data) ? $this->validator->validate($version, (array) $data['values'], false) : null;

        return DB::transaction(function () use ($user, $device, $changes, $place, $values, $version) {
            if (array_key_exists('serial_number', $changes) || array_key_exists('inventory_number', $changes)) {
                $this->assertUnique($device->manufacturer_id, $changes['serial_number'] ?? $device->serial_number, $changes['inventory_number'] ?? $device->inventory_number, $device->organization_id, $device->id);
            }
            if ($values !== null) {
                $changes['field_values'] = $values ?: null;
                $changes['incomplete'] = $this->validator->missingRequired($version, $values) !== [];
            }
            try {
                $device->update($changes + ($place ?? []));
            } catch (UniqueConstraintViolationException) {
                $this->fail('serial_number', 'devices.duplicate');
            }
            if ($values !== null) {
                $this->indexer->sync($device->id, $device->tenant_id, $version, $values);
            }
            if ($place !== null && $device->wasChanged(['site_id', 'room_id', 'department_id'])) {
                $this->assign($device, $user);
            }

            return $device->refresh();
        });
    }

    public function decommission(User $user, Device $device, string $date, string $reason): Device
    {
        $this->assertEditable($device);

        return DB::transaction(function () use ($user, $device, $date, $reason) {
            $previous = $device->operating_status;
            $device->update(['operating_status' => OperatingStatus::OutOfService, 'decommissioned_on' => $date, 'decommission_reason' => $reason]);
            DeviceStatusEvent::query()->create([
                'tenant_id' => $device->tenant_id, 'organization_id' => $device->organization_id, 'device_id' => $device->id, 'status' => OperatingStatus::OutOfService,
                'previous_status' => $previous, 'reason' => $reason, 'user_id' => $user->id, 'user_name' => $user->name, 'occurred_at' => now(),
            ]);
            $this->audit->record(AuditEventType::StatusChanged, $device, ['from' => $previous->value, 'to' => OperatingStatus::OutOfService->value, 'reason' => $reason]);

            return $device->refresh();
        });
    }

    private function assertEditable(Device $device): void
    {
        if ($device->isDecommissioned()) {
            $this->fail('device', 'devices.decommissioned');
        }
    }

    /** Neue Zuordnung anhängen und die bisherige schließen. */
    private function assign(Device $device, User $user): void
    {
        DeviceAssignment::query()->where('device_id', $device->id)->whereNull('valid_until')->update(['valid_until' => now()]);
        DeviceAssignment::query()->create([
            'tenant_id' => $device->tenant_id, 'organization_id' => $device->organization_id, 'device_id' => $device->id, 'site_id' => $device->site_id,
            'room_id' => $device->room_id, 'department_id' => $device->department_id, 'valid_from' => now(), 'assigned_by' => $user->id,
        ]);
    }

    /**
     * Standort, Raum und Abteilung prüfen: nur sichtbare Standorte der Kundenorganisation; Raum und Abteilung gehören zum Standort.
     *
     * @param  array<string, mixed>  $data
     * @return array{site_id: ?string, room_id: ?string, department_id: ?string}
     */
    private function place(User $user, string $organizationId, array $data): array
    {
        $siteId = $data['site_id'] ?? null;
        $roomId = $siteId ? ($data['room_id'] ?? null) : null;
        $departmentId = $siteId ? ($data['department_id'] ?? null) : null;
        if ($siteId !== null) {
            Site::query()->visibleTo($user)->where('organization_id', $organizationId)->find($siteId) ?? $this->fail('site_id', 'devices.site_unknown');
            if ($roomId !== null && ! SiteRoom::query()->where('site_id', $siteId)->whereKey($roomId)->exists()) {
                $this->fail('room_id', 'devices.room_unknown');
            }
            if ($departmentId !== null && ! Department::query()->where('site_id', $siteId)->whereKey($departmentId)->exists()) {
                $this->fail('department_id', 'devices.department_unknown');
            }
        } elseif (! $user->hasPermission('sites.view_all') && ($data['site_id'] ?? null) === null) {
            $this->fail('site_id', 'devices.site_required');
        }

        return ['site_id' => $siteId, 'room_id' => $roomId, 'department_id' => $departmentId];
    }

    /** Freigegebene Typversion: die angegebene oder die neueste. */
    private function typeVersion(DeviceType $type, ?string $versionId): DeviceTypeVersion
    {
        $query = DeviceTypeVersion::query()->where('device_type_id', $type->id)->where('status', ReleaseStatus::Approved);

        return ($versionId ? $query->whereKey($versionId)->first() : $query->orderByDesc('version')->first()) ?? $this->fail('device_type_version_id', 'devices.type_version_unavailable');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: ?string, 1: ?string, 2: ?string} Modell, Revision, Hersteller
     */
    private function catalogReferences(DeviceType $type, array $data): array
    {
        $modelId = $data['device_model_id'] ?? null;
        $revisionId = $data['model_revision_id'] ?? null;
        if ($revisionId !== null) {
            $revision = ModelRevision::query()->where('status', ReleaseStatus::Approved)->find($revisionId) ?? $this->fail('model_revision_id', 'devices.revision_unavailable');
            if ($modelId !== null && $modelId !== $revision->device_model_id) {
                $this->fail('model_revision_id', 'devices.revision_mismatch');
            }
            $modelId = $revision->device_model_id;
        }
        $model = $modelId === null ? null : (DeviceModel::query()->find($modelId) ?? $this->fail('device_model_id', 'devices.model_unknown'));
        if ($model !== null && $model->device_type_id !== $type->id) {
            $this->fail('device_model_id', 'devices.model_type_mismatch');
        }

        return [$model?->id, $revisionId, $model?->manufacturer_id ?? ($data['manufacturer_id'] ?? null)];
    }

    /** Dublettenprüfung im Mandanten (Hersteller + Seriennummer; Inventarnummer je Kunde). */
    private function assertUnique(?string $manufacturerId, ?string $serial, ?string $inventory, string $organizationId, ?string $exceptId = null): void
    {
        $normalized = $this->normalize($serial);
        if ($normalized !== null && Device::query()->where('manufacturer_id', $manufacturerId)->where('serial_normalized', $normalized)->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->exists()) {
            $this->fail('serial_number', 'devices.duplicate');
        }
        if ($inventory !== null && Device::query()->where('organization_id', $organizationId)->where('inventory_number', $inventory)->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->exists()) {
            $this->fail('inventory_number', 'devices.duplicate_inventory');
        }
    }

    private function normalize(?string $serial): ?string
    {
        $n = $serial === null ? '' : mb_strtoupper((string) preg_replace('/\s+/u', '', $serial));

        return $n === '' ? null : $n;
    }

    private function fail(string $field, string $key): never
    {
        throw ValidationException::withMessages([$field => __($key)]);
    }
}
