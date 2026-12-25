<?php

namespace App\Handover\Categories;

use App\Handover\HandoverCategory;
use App\Handover\HandoverContext;
use App\Models\Device;
use App\Models\DeviceComponentLink;

/** Verbaute Komponenten (Konzept 7.2): übernommen gehen sie als eigene Geräte mit; sonst werden die Verknüpfungen beendet und die Komponenten bleiben beim Vorbesitzer. */
class Components implements HandoverCategory
{
    public function key(): string
    {
        return 'components';
    }

    public function default(): bool
    {
        return true;
    }

    public function mandatory(): bool
    {
        return false;
    }

    public function count(Device $device): int
    {
        return DeviceComponentLink::query()->where('parent_device_id', $device->id)->whereNull('detached_at')->count();
    }

    public function apply(HandoverContext $context, bool $carried): void
    {
        $links = DeviceComponentLink::query()->where('parent_device_id', $context->device->id)->whereNull('detached_at')->get();
        if (! $carried) {
            DeviceComponentLink::query()->whereIn('id', $links->pluck('id'))->update(['detached_at' => now(), 'detached_by' => $context->user->id, 'detach_reason' => 'handover']);
            $context->archive['detached_components'] = $links->pluck('child_device_id')->all();

            return;
        }
        foreach ($links as $link) {
            $child = Device::query()->findOrFail($link->child_device_id);
            CoreData::move($context, $child);
            $context->devices[] = $child;
        }
        DeviceComponentLink::query()->where('parent_device_id', $context->device->id)->update(['organization_id' => $context->to->id]);
    }
}
