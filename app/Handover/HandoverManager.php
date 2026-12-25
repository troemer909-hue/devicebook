<?php

namespace App\Handover;

use App\Actions\Devices\QrTokenManager;
use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Models\Department;
use App\Models\Device;
use App\Models\DeviceHandover;
use App\Models\FieldDefinition;
use App\Models\Organization;
use App\Models\Site;
use App\Models\SiteRoom;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Übergabe-Assistent (DB-061, Konzept 5.2): Gerät samt gewählten Datenkategorien an einen anderen Kunden desselben Mandanten übergeben.
 * Nur die Serviceorganisation (Recht devices.handover); der Vorbesitzer verliert den Zugriff und behält eine unveränderliche Archivkopie;
 * der QR-Code wird neu ausgestellt. Eine Rückgängigmachung gibt es nicht, nur eine neue Übergabe.
 */
class HandoverManager
{
    public function __construct(private readonly TenantContext $context, private readonly AuditLogger $audit, private readonly QrTokenManager $qr) {}

    /** @return HandoverCategory[] */
    public function categories(): array
    {
        return array_map(fn (string $class) => app($class), config('handover.categories'));
    }

    /** @return HandoverBlocker[] */
    public function blockers(): array
    {
        return array_map(fn (string $class) => app($class), config('handover.blockers'));
    }

    /** @return array{categories: array<int, array<string, mixed>>, blockers: array<int, array<string, mixed>>} */
    public function preview(Device $device): array
    {
        return [
            'categories' => array_map(fn (HandoverCategory $c) => ['key' => $c->key(), 'default' => $c->default(), 'mandatory' => $c->mandatory(), 'count' => $c->count($device)], $this->categories()),
            'blockers' => $this->openItems($device),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: DeviceHandover, 1: string} Übergabe und neuer QR-Token (Klartext, nur jetzt verfügbar)
     */
    public function handOver(User $user, Device $device, array $data): array
    {
        if ($device->isDecommissioned()) {
            $this->fail('device', 'handover.decommissioned');
        }
        $to = Organization::query()->find($data['target_organization_id']) ?? $this->fail('target_organization_id', 'handover.target_unknown');
        if ($to->id === $device->organization_id) {
            $this->fail('target_organization_id', 'handover.same_organization');
        }
        $from = Organization::query()->findOrFail($device->organization_id);
        $place = $this->place($user, $to, $data);
        $carried = $this->selection($data['categories'] ?? []);
        $open = $this->openItems($device);
        $transfer = ($data['open_items'] ?? 'block') === 'transfer';
        if ($open !== [] && ! $transfer) {
            throw ValidationException::withMessages(['open_items' => __('handover.open_items', ['items' => implode(', ', array_map(fn ($o) => $o['count'].'× '.$o['key'], $open))])]);
        }

        return $this->context->runAsSystem('devices.handover', fn () => DB::transaction(function () use ($user, $device, $to, $from, $place, $carried, $transfer, $data) {
            $ctx = new HandoverContext($device, $from, $to, $user, (string) Str::uuid(), $place);
            $ctx->archive = [
                'from' => ['id' => $from->id, 'name' => $from->name], 'to' => ['id' => $to->id, 'name' => $to->name], 'device_type' => $device->type?->name,
                'fields' => FieldDefinition::query()->where('device_type_version_id', $device->device_type_version_id)->pluck('label', 'key')->all(),
            ];
            foreach ($this->categories() as $category) {
                $category->apply($ctx, $carried[$category->key()]);
            }
            if ($transfer) {
                foreach ($this->blockers() as $blocker) {
                    foreach ($ctx->devices as $d) {
                        $blocker->transfer($d, $to);
                    }
                }
            }
            $handover = DeviceHandover::query()->create([
                'id' => $ctx->handoverId, 'tenant_id' => $device->tenant_id, 'organization_id' => $from->id, 'to_organization_id' => $to->id, 'device_id' => $device->id, 'reason' => $data['reason'],
                'handover_date' => $data['handover_date'], 'categories' => $carried, 'open_items' => $transfer ? 'transfer' : 'block', 'device_ids' => $ctx->deviceIds(), 'archive' => $ctx->archive,
                'note' => $data['note'] ?? null, 'performed_by' => $user->id, 'performed_by_name' => $user->name,
            ]);
            [, $plain] = $this->qr->reissue($user, $device->refresh(), 'handover');
            $this->audit->record(AuditEventType::DeviceHandedOver, $device, [
                'handover' => $handover->id, 'from' => $from->id, 'to' => $to->id, 'reason' => $data['reason'], 'categories' => $carried, 'devices' => $ctx->deviceIds(),
            ], $user, $device->tenant_id, $from->id);

            return [$handover, $plain];
        }));
    }

    /** @return array<int, array{key: string, count: int}> */
    private function openItems(Device $device): array
    {
        $open = [];
        foreach ($this->blockers() as $blocker) {
            $n = $blocker->open($device);
            if ($n > 0) {
                $open[] = ['key' => $blocker->key(), 'count' => $n];
            }
        }

        return $open;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, bool>
     */
    private function selection(array $input): array
    {
        $known = [];
        foreach ($this->categories() as $c) {
            $known[$c->key()] = $c;
        }
        if ($unknown = array_diff(array_keys($input), array_keys($known))) {
            $this->fail('categories', 'handover.category_unknown', ['category' => reset($unknown)]);
        }
        $out = [];
        foreach ($known as $key => $c) {
            $out[$key] = $c->mandatory() ? true : (bool) ($input[$key] ?? $c->default());
        }

        return $out;
    }

    /** @return array{site_id: string, room_id: ?string, department_id: ?string} */
    private function place(User $user, Organization $to, array $data): array
    {
        $site = Site::query()->visibleTo($user)->where('organization_id', $to->id)->find($data['site_id']) ?? $this->fail('site_id', 'handover.site_unknown');
        $room = $data['room_id'] ?? null;
        $department = $data['department_id'] ?? null;
        if ($room !== null && ! SiteRoom::query()->where('site_id', $site->id)->whereKey($room)->exists()) {
            $this->fail('room_id', 'devices.room_unknown');
        }
        if ($department !== null && ! Department::query()->where('site_id', $site->id)->whereKey($department)->exists()) {
            $this->fail('department_id', 'devices.department_unknown');
        }

        return ['site_id' => $site->id, 'room_id' => $room, 'department_id' => $department];
    }

    private function fail(string $field, string $key, array $replace = []): never
    {
        throw ValidationException::withMessages([$field => __($key, $replace)]);
    }
}
