<?php

namespace App\Warranty;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Deadlines\DeadlineCalculator;
use App\Deadlines\DeadlineInput;
use App\Deadlines\RuleSpec;
use App\DueDates\DueDateStore;
use App\Models\Device;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use App\Models\WarrantyExtension;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Garantieverwaltung (DB-086, Konzept 13). Der Ablauf wird mit dem reinen DeadlineCalculator bewertet (Start + Laufzeit in Tagen, Vorwarnzeit je Garantie)
 * und in due_dates (Art „warranty“) geführt; dadurch stehen Dashboard, Hinweise und Übergabe auf derselben Fristenbasis. Ein Garantiefall dokumentiert
 * Meldung und Entscheidung und erzeugt nie automatisch einen Anspruch.
 */
class WarrantyManager
{
    public function __construct(private readonly DeadlineCalculator $calculator, private readonly DueDateStore $dueDates, private readonly AuditLogger $audit) {}

    /** @param  array<string, mixed>  $data  kind, provider?, starts_on, ends_on|duration_months, warn_days?, terms?, note? */
    public function create(User $user, Device $device, array $data): Warranty
    {
        if ($device->isDecommissioned()) {
            throw ValidationException::withMessages(['device' => __('devices.decommissioned')]);
        }
        $start = CarbonImmutable::parse($data['starts_on']);
        $end = isset($data['ends_on']) ? CarbonImmutable::parse($data['ends_on']) : (isset($data['duration_months']) ? $start->addMonthsNoOverflow((int) $data['duration_months']) : null);
        if ($end === null || $end->lessThan($start)) {
            throw ValidationException::withMessages(['ends_on' => __('warranty.end_before_start')]);
        }

        return DB::transaction(function () use ($user, $device, $data, $start, $end) {
            $w = Warranty::query()->create([
                'tenant_id' => $device->tenant_id, 'organization_id' => $device->organization_id, 'device_id' => $device->id, 'kind' => $data['kind'] ?? 'manufacturer',
                'provider' => $data['provider'] ?? null, 'starts_on' => $start->toDateString(), 'ends_on' => $end->toDateString(), 'warn_days' => $data['warn_days'] ?? 90,
                'terms' => $data['terms'] ?? null, 'note' => $data['note'] ?? null, 'content_language' => $user->locale ?? 'de', 'created_by' => $user->id,
            ]);
            $this->sync($w->load('extensions'));
            $this->audit->record(AuditEventType::WarrantyCreated, $w, ['device' => $device->id, 'ends_on' => $end->toDateString()], $user);

            return $w->refresh();
        });
    }

    /** @param  array<string, mixed>  $data  provider, terms, note, warn_days */
    public function update(User $user, Warranty $warranty, array $data): Warranty
    {
        $warranty->update(array_intersect_key($data, array_flip(['provider', 'terms', 'note', 'warn_days'])));
        $this->sync($warranty->load('extensions'));

        return $warranty->refresh();
    }

    public function extend(User $user, Warranty $warranty, string $newEndsOn, ?string $reason): Warranty
    {
        $warranty->load('extensions');
        $current = $warranty->effectiveEnd();
        if ($newEndsOn <= $current) {
            throw ValidationException::withMessages(['new_ends_on' => __('warranty.extension_not_later', ['date' => $current])]);
        }
        DB::transaction(function () use ($user, $warranty, $current, $newEndsOn, $reason) {
            WarrantyExtension::query()->create([
                'tenant_id' => $warranty->tenant_id, 'organization_id' => $warranty->organization_id, 'warranty_id' => $warranty->id, 'device_id' => $warranty->device_id,
                'previous_ends_on' => $current, 'new_ends_on' => $newEndsOn, 'reason' => $reason, 'created_by' => $user->id,
            ]);
            $this->sync($warranty->load('extensions'));
            $this->audit->record(AuditEventType::WarrantyExtended, $warranty, ['from' => $current, 'to' => $newEndsOn], $user);
        });

        return $warranty->refresh()->load('extensions');
    }

    /** @param  array<string, mixed>  $data  reported_on, description, service_request_id? */
    public function addClaim(User $user, Warranty $warranty, array $data): WarrantyClaim
    {
        $requestId = $data['service_request_id'] ?? null;
        if ($requestId !== null && ! ServiceRequest::query()->where('device_id', $warranty->device_id)->whereKey($requestId)->exists()) {
            throw ValidationException::withMessages(['service_request_id' => __('warranty.request_unknown')]);
        }
        $claim = WarrantyClaim::query()->create([
            'tenant_id' => $warranty->tenant_id, 'organization_id' => $warranty->organization_id, 'warranty_id' => $warranty->id, 'device_id' => $warranty->device_id,
            'service_request_id' => $requestId, 'reported_on' => $data['reported_on'], 'description' => $data['description'], 'status' => 'open', 'content_language' => $user->locale ?? 'de', 'created_by' => $user->id,
        ]);
        $this->audit->record(AuditEventType::WarrantyClaimRecorded, $warranty, ['claim' => $claim->id], $user);

        return $claim;
    }

    /** Entscheidung festhalten: offen → angenommen/abgelehnt → abgeschlossen. */
    public function decideClaim(User $user, WarrantyClaim $claim, string $status, ?string $note, ?string $decidedOn): WarrantyClaim
    {
        $allowed = ['open' => ['accepted', 'rejected', 'closed'], 'accepted' => ['closed'], 'rejected' => ['closed'], 'closed' => []];
        if (! in_array($status, $allowed[$claim->status] ?? [], true)) {
            throw ValidationException::withMessages(['status' => __('warranty.claim_transition', ['from' => $claim->status, 'to' => $status])]);
        }
        $claim->forceFill(['status' => $status, 'decision_note' => $note ?? $claim->decision_note, 'decided_on' => in_array($status, ['accepted', 'rejected'], true) ? ($decidedOn ?? now()->toDateString()) : $claim->decided_on])->save();
        $this->audit->record(AuditEventType::WarrantyClaimDecided, $claim, ['status' => $status], $user);

        return $claim->refresh();
    }

    /**
     * Fristbewertung am Stichtag (Standard: heute am Standort).
     *
     * @return array{status: string, days_remaining: ?int, ends_on: string}
     */
    public function status(Warranty $warranty, ?string $on = null): array
    {
        $end = $warranty->effectiveEnd();
        $start = $warranty->starts_on->toDateString();
        $days = (int) (new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->format('%a');
        $tz = $this->timezone($warranty);
        $now = $on ? new DateTimeImmutable($on, new DateTimeZone($tz)) : new DateTimeImmutable('now', new DateTimeZone($tz));
        $result = $this->calculator->calculate(new RuleSpec('time', $days, 'days', null, 'last_done', null, null, (int) $warranty->warn_days), new DeadlineInput($now, $tz, lastDoneDate: $start));

        return ['status' => $result->status->value, 'days_remaining' => $result->daysRemaining, 'ends_on' => $end];
    }

    /** Gespeicherten Fristenstatus (due_dates, Art „warranty“) nachführen; ausgemusterte Geräte haben keine Garantiefrist mehr. */
    public function sync(Warranty $warranty): void
    {
        $device = Device::query()->with('site')->find($warranty->device_id);
        if (! $device || $device->isDecommissioned()) {
            $this->dueDates->forget('warranty', $warranty->id);

            return;
        }
        $tz = $this->timezone($warranty);
        $s = $this->status($warranty->loadMissing('extensions'), CarbonImmutable::now(new DateTimeZone($tz))->format('Y-m-d'));
        $this->dueDates->record('warranty', $warranty, 'warranty', $device->id, $warranty->organization_id, $tz, ['status' => $s['status'], 'due_on' => $s['ends_on'], 'days_remaining' => $s['days_remaining']]);
    }

    private function timezone(Warranty $warranty): string
    {
        return Device::query()->with('site')->find($warranty->device_id)?->site?->timezone ?: 'Europe/Berlin';
    }
}
