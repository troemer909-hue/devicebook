<?php

namespace App\Handover\Categories;

use App\Handover\HandoverCategory;
use App\Handover\HandoverContext;
use App\Models\CounterReading;
use App\Models\Device;
use App\Models\DeviceAssignment;
use App\Models\DeviceQrToken;
use App\Models\DeviceStatusEvent;
use App\Models\DueDate;
use App\Models\DueDateChange;
use App\Models\Finding;
use App\Models\Installation;
use App\Models\MaintenancePlan;
use App\Models\MaintenanceTask;
use App\Models\ResultVersion;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use App\Models\WarrantyExtension;

/** Stammdaten, technische Werte und Statusverlauf: immer übernommen. Neue Zuordnung (Standort Pflicht); der Vorbesitzer behält seine Zuordnungshistorie. */
class CoreData implements HandoverCategory
{
    public function key(): string
    {
        return 'core';
    }

    public function default(): bool
    {
        return true;
    }

    public function mandatory(): bool
    {
        return true;
    }

    public function count(Device $device): int
    {
        return 1 + DeviceStatusEvent::query()->where('device_id', $device->id)->count();
    }

    public function apply(HandoverContext $context, bool $carried): void
    {
        self::move($context, $context->device);
    }

    /** Gerät samt Statusverlauf an den neuen Kunden: Zuordnung neu, alte QR-Token stillgelegt. */
    public static function move(HandoverContext $ctx, Device $device): void
    {
        $archive = [
            'name' => $device->name, 'serial_number' => $device->serial_number, 'inventory_number' => $device->inventory_number, 'purchased_on' => $device->purchased_on?->toDateString(),
            'commissioned_on' => $device->commissioned_on?->toDateString(), 'status' => $device->operating_status->value, 'values' => $device->field_values ?? (object) [],
            'site_id' => $device->site_id, 'room_id' => $device->room_id, 'department_id' => $device->department_id,
        ];
        $ctx->archive['devices'][$device->id] = $archive + [
            'assignments' => DeviceAssignment::query()->where('device_id', $device->id)->orderBy('valid_from')->get(['site_id', 'room_id', 'department_id', 'valid_from', 'valid_until'])->toArray(),
            'status_events' => DeviceStatusEvent::query()->where('device_id', $device->id)->orderBy('occurred_at')->get(['status', 'previous_status', 'reason', 'user_name', 'occurred_at'])->toArray(),
        ];
        DeviceAssignment::query()->where('device_id', $device->id)->whereNull('valid_until')->update(['valid_until' => now()]);
        DeviceStatusEvent::query()->where('device_id', $device->id)->update(['organization_id' => $ctx->to->id]);
        Installation::query()->where('device_id', $device->id)->update(['organization_id' => $ctx->to->id]);
        CounterReading::query()->where('device_id', $device->id)->update(['organization_id' => $ctx->to->id]);
        MaintenancePlan::query()->where('device_id', $device->id)->update(['organization_id' => $ctx->to->id]);
        MaintenanceTask::query()->where('device_id', $device->id)->update(['organization_id' => $ctx->to->id]);
        Finding::query()->where('device_id', $device->id)->update(['organization_id' => $ctx->to->id]);
        ResultVersion::query()->whereIn('maintenance_task_id', MaintenanceTask::query()->where('device_id', $device->id)->select('id'))->update(['organization_id' => $ctx->to->id]);
        // Garantien hängen am Gerät und gehen mit über (Konzept 5.2/13)
        Warranty::query()->where('device_id', $device->id)->update(['organization_id' => $ctx->to->id]);
        WarrantyExtension::query()->where('device_id', $device->id)->update(['organization_id' => $ctx->to->id]);
        WarrantyClaim::query()->where('device_id', $device->id)->update(['organization_id' => $ctx->to->id]);
        DueDate::query()->where('device_id', $device->id)->update(['organization_id' => $ctx->to->id]);
        DueDateChange::query()->where('device_id', $device->id)->update(['organization_id' => $ctx->to->id]);
        DeviceQrToken::query()->where('device_id', $device->id)->where('status', 'active')->update(['status' => 'deactivated', 'deactivated_at' => now(), 'deactivated_by' => $ctx->user->id, 'deactivation_reason' => 'handover']);
        $device->forceFill(['organization_id' => $ctx->to->id, 'site_id' => $ctx->place['site_id'], 'room_id' => $ctx->place['room_id'], 'department_id' => $ctx->place['department_id']])->save();
        DeviceAssignment::query()->create([
            'tenant_id' => $device->tenant_id, 'organization_id' => $ctx->to->id, 'device_id' => $device->id, 'site_id' => $ctx->place['site_id'], 'room_id' => $ctx->place['room_id'],
            'department_id' => $ctx->place['department_id'], 'valid_from' => now(), 'assigned_by' => $ctx->user->id,
        ]);
    }
}
