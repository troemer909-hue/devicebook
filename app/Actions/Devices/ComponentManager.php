<?php

namespace App\Actions\Devices;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Models\Device;
use App\Models\DeviceComponentLink;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Komponenten und Zubehör (Konzept 7.3): anbauen, abbauen, tauschen. Regeln: gleicher Kunde, keine Zyklen, ein Gerät hat höchstens einen
 * aktuellen Träger, außer Betrieb genommene Geräte lassen sich nicht verändern. Der Tausch bleibt als Historie erhalten.
 */
class ComponentManager
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function attach(User $user, Device $parent, string $childId, ?string $label): DeviceComponentLink
    {
        return DB::transaction(fn () => $this->link($user, $parent, $childId, $label));
    }

    public function detach(User $user, DeviceComponentLink $link, string $reason): DeviceComponentLink
    {
        $this->assertActive($link);
        $this->assertEditable($link->parent, $link->child);
        $link->update(['detached_at' => now(), 'detached_by' => $user->id, 'detach_reason' => $reason]);
        $this->audit->record(AuditEventType::ComponentDetached, $link->parent, ['child_device_id' => $link->child_device_id, 'reason' => $reason]);

        return $link->refresh();
    }

    /** Tausch: die alte Komponente wird abgebaut, die neue am selben Träger angebaut (in einem Schritt). */
    public function swap(User $user, DeviceComponentLink $link, string $newChildId, string $reason): DeviceComponentLink
    {
        $this->assertActive($link);

        return DB::transaction(function () use ($user, $link, $newChildId, $reason) {
            $this->assertEditable($link->parent, $link->child);
            $link->update(['detached_at' => now(), 'detached_by' => $user->id, 'detach_reason' => $reason]);
            $new = $this->link($user, $link->parent, $newChildId, $link->label);
            $link->update(['replaced_by_link_id' => $new->id]);
            $this->audit->record(AuditEventType::ComponentSwapped, $link->parent, ['from' => $link->child_device_id, 'to' => $newChildId, 'reason' => $reason]);

            return $new;
        });
    }

    private function link(User $user, Device $parent, string $childId, ?string $label): DeviceComponentLink
    {
        $child = Device::query()->visibleTo($user)->find($childId) ?? $this->fail('child_device_id', 'devices.component_unknown');
        $this->assertEditable($parent, $child);
        if ($child->id === $parent->id) {
            $this->fail('child_device_id', 'devices.component_self');
        }
        if ($child->organization_id !== $parent->organization_id) {
            $this->fail('child_device_id', 'devices.component_other_customer');
        }
        if (DeviceComponentLink::query()->where('child_device_id', $child->id)->whereNull('detached_at')->exists()) {
            $this->fail('child_device_id', 'devices.component_taken');
        }
        if ($this->isAncestor($child->id, $parent->id)) {
            $this->fail('child_device_id', 'devices.component_cycle');
        }
        $link = DeviceComponentLink::query()->create([
            'tenant_id' => $parent->tenant_id, 'organization_id' => $parent->organization_id, 'parent_device_id' => $parent->id, 'child_device_id' => $child->id,
            'label' => $label, 'attached_at' => now(), 'attached_by' => $user->id,
        ]);
        $this->audit->record(AuditEventType::ComponentAttached, $parent, ['child_device_id' => $child->id, 'label' => $label]);

        return $link;
    }

    /** Ist $candidate ein (mittelbarer) Träger von $deviceId? Läuft die aktuellen Verknüpfungen nach oben; bricht bei Zyklen in Altdaten ab. */
    private function isAncestor(string $deviceId, string $candidate): bool
    {
        $seen = [];
        $current = $candidate;
        while ($current !== null && ! isset($seen[$current])) {
            if ($current === $deviceId) {
                return true;
            }
            $seen[$current] = true;
            $current = DeviceComponentLink::query()->where('child_device_id', $current)->whereNull('detached_at')->value('parent_device_id');
        }

        return false;
    }

    private function assertActive(DeviceComponentLink $link): void
    {
        if (! $link->isActive()) {
            $this->fail('link', 'devices.component_detached');
        }
    }

    private function assertEditable(Device ...$devices): void
    {
        foreach ($devices as $d) {
            if ($d->isDecommissioned()) {
                $this->fail('device', 'devices.decommissioned');
            }
        }
    }

    private function fail(string $field, string $key): never
    {
        throw ValidationException::withMessages([$field => __($key)]);
    }
}
