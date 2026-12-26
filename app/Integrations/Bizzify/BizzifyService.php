<?php

namespace App\Integrations\Bizzify;

use App\Actions\Devices\DeviceManager;
use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Models\Device;
use App\Models\ExternalReference;
use App\Models\IntegrationConfig;
use App\Models\IntegrationOutbox;
use App\Models\IntegrationSuggestion;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\WorkOrder;
use App\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Bizzify-Anbindung nur für den Eastcon-Mandanten (DB-097/098, Konzept 17.3). Für jeden anderen Mandanten ist sie nicht verfügbar (404). Alles
 * ist optional: Fällt Bizzify aus, melden die Aufrufe „nicht erreichbar“, DeviceBook arbeitet unverändert weiter. Es wird nichts automatisch angelegt:
 * Importvorschläge brauchen eine Bestätigung. Rückmeldungen enthalten nur Kennungen (Kontakt, Vorgang, Seriennummer, Datum, Minuten), keine Personen.
 */
class BizzifyService
{
    private const SYSTEM = 'bizzify';

    public function __construct(private readonly BizzifyClient $client, private readonly TenantContext $context, private readonly AuditLogger $audit, private readonly DeviceManager $devices) {}

    public function availableFor(string $tenantId): bool
    {
        $id = config('integrations.bizzify.tenant_id');

        return is_string($id) && $id !== '' && $id === $tenantId;
    }

    public function active(): bool
    {
        return $this->availableFor($this->context->tenantId()) && $this->configured() && (bool) IntegrationConfig::query()->where('provider', self::SYSTEM)->value('enabled');
    }

    private function configured(): bool
    {
        return ! empty(config('integrations.bizzify.base_url')) && ! empty(config('integrations.bizzify.token'));
    }

    /** @return array<string, mixed> */
    public function status(): array
    {
        $c = IntegrationConfig::query()->where('provider', self::SYSTEM)->first();

        return [
            'available' => $this->availableFor($this->context->tenantId()), 'configured' => $this->configured(), 'enabled' => (bool) $c?->enabled,
            'last_status' => $c?->last_status, 'last_checked_at' => $c?->last_checked_at?->toIso8601String(),
            'pending_feedback' => IntegrationOutbox::query()->where('provider', self::SYSTEM)->whereIn('status', ['pending', 'failed'])->count(),
        ];
    }

    public function setEnabled(User $user, bool $enabled): array
    {
        $this->requireAvailable();
        if ($enabled && ! $this->configured()) {
            throw ValidationException::withMessages(['enabled' => __('integrations.not_configured')]);
        }
        IntegrationConfig::query()->updateOrCreate(['tenant_id' => $this->context->tenantId(), 'provider' => self::SYSTEM], ['enabled' => $enabled]);
        $this->audit->record(AuditEventType::IntegrationConfigured, null, ['provider' => self::SYSTEM, 'enabled' => $enabled], $user);

        return $this->status();
    }

    /** @return array<int, array{id: string, name: string}> */
    public function searchContacts(string $query): array
    {
        $this->requireActive();

        return $this->guard(fn () => $this->client->contacts($query));
    }

    /** Vorschläge für eine Kundenorganisation: Kontakte mit ähnlichem Namen, ähnlichste zuerst. @return array<int, array{id: string, name: string, score: int, linked_elsewhere: bool}> */
    public function matches(Organization $organization): array
    {
        $this->requireActive();
        $contacts = $this->guard(fn () => $this->client->contacts($organization->name));
        $taken = ExternalReference::query()->where(['system' => self::SYSTEM, 'entity_type' => 'organization'])->where('entity_id', '!=', $organization->id)->pluck('external_id')->all();
        $out = array_map(function ($c) use ($organization, $taken) {
            similar_text(mb_strtolower($organization->name), mb_strtolower($c['name']), $pct);

            return ['id' => $c['id'], 'name' => $c['name'], 'score' => (int) round($pct), 'linked_elsewhere' => in_array($c['id'], $taken, true)];
        }, $contacts);
        usort($out, fn ($a, $b) => $b['score'] <=> $a['score']);

        return $out;
    }

    public function link(User $user, Organization $organization, string $externalId): ExternalReference
    {
        $this->requireActive();
        try {
            $ref = ExternalReference::query()->updateOrCreate(
                ['system' => self::SYSTEM, 'entity_type' => 'organization', 'entity_id' => $organization->id],
                ['tenant_id' => $organization->tenant_id, 'organization_id' => $organization->id, 'external_id' => $externalId, 'created_by' => $user->id],
            );
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['external_id' => __('integrations.contact_taken')]);
        }
        $this->audit->record(AuditEventType::IntegrationLinked, $organization, ['provider' => self::SYSTEM, 'external_id' => $externalId], $user);

        return $ref;
    }

    public function unlink(User $user, Organization $organization): void
    {
        $this->requireActive();
        ExternalReference::query()->where(['system' => self::SYSTEM, 'entity_type' => 'organization', 'entity_id' => $organization->id])->delete();
        $this->audit->record(AuditEventType::IntegrationUnlinked, $organization, ['provider' => self::SYSTEM], $user);
    }

    public function referenceFor(Organization $organization): ?string
    {
        return ExternalReference::query()->where(['system' => self::SYSTEM, 'entity_type' => 'organization', 'entity_id' => $organization->id])->value('external_id');
    }

    /** Verkaufte Seriennummern als Importvorschläge übernehmen (je externer Kennung einmal). @return int Anzahl neuer Vorschläge */
    public function pull(): int
    {
        $this->requireActive();
        $new = 0;
        foreach ($this->guard(fn () => $this->client->serialNumbers()) as $s) {
            $row = IntegrationSuggestion::query()->firstOrCreate(
                ['tenant_id' => $this->context->tenantId(), 'provider' => self::SYSTEM, 'external_id' => $s['id']],
                ['serial_number' => $s['serial_number'], 'product_name' => $s['product_name'], 'contact_external_id' => $s['contact_id'], 'sold_on' => $s['sold_on'], 'status' => 'pending'],
            );
            $new += $row->wasRecentlyCreated ? 1 : 0;
        }
        IntegrationConfig::query()->where('provider', self::SYSTEM)->update(['last_status' => 'ok', 'last_checked_at' => now()]);

        return $new;
    }

    /** @return array<int, array<string, mixed>> */
    public function suggestions(string $status = 'pending'): array
    {
        $refs = ExternalReference::query()->where(['system' => self::SYSTEM, 'entity_type' => 'organization'])->pluck('entity_id', 'external_id');

        return IntegrationSuggestion::query()->where('provider', self::SYSTEM)->where('status', $status)->orderBy('sold_on')->orderBy('id')->get()
            ->map(fn ($s) => ['id' => $s->id, 'serial_number' => $s->serial_number, 'product_name' => $s->product_name, 'sold_on' => $s->sold_on?->toDateString(), 'status' => $s->status, 'suggested_organization_id' => $refs[$s->contact_external_id] ?? null, 'device_id' => $s->device_id])->all();
    }

    /** Bestätigung: Aus dem Vorschlag wird erst jetzt ein Gerät, mit den Angaben der bestätigenden Person. @param  array<string, mixed>  $data */
    public function accept(User $user, string $suggestionId, array $data): Device
    {
        $this->requireActive();
        $s = IntegrationSuggestion::query()->where('provider', self::SYSTEM)->find($suggestionId);
        if (! $s || $s->status !== 'pending') {
            throw new HttpException(404);
        }

        return DB::transaction(function () use ($user, $s, $data) {
            $device = $this->devices->create($user, $data + ['name' => $s->product_name ?: ($s->serial_number ?: 'Bizzify'), 'serial_number' => $s->serial_number, 'purchased_on' => $s->sold_on?->toDateString()]);
            $s->forceFill(['status' => 'accepted', 'device_id' => $device->id])->save();
            ExternalReference::query()->create(['tenant_id' => $device->tenant_id, 'organization_id' => $device->organization_id, 'system' => self::SYSTEM, 'entity_type' => 'device', 'entity_id' => $device->id, 'external_id' => $s->external_id, 'created_by' => $user->id]);
            $this->audit->record(AuditEventType::IntegrationImported, $device, ['provider' => self::SYSTEM, 'suggestion' => $s->id], $user);

            return $device;
        });
    }

    public function dismiss(string $suggestionId): void
    {
        $this->requireActive();
        $s = IntegrationSuggestion::query()->where('provider', self::SYSTEM)->where('status', 'pending')->find($suggestionId) ?? throw new HttpException(404);
        $s->forceFill(['status' => 'dismissed'])->save();
    }

    /** Abgeschlossenen Serviceeinsatz zur Rückmeldung vormerken (einmal je Vorgang); schickt sofort nichts. */
    public function queueFeedback(ServiceRequest $request): void
    {
        if (! $this->active()) {
            return;
        }
        $device = Device::query()->find($request->device_id);
        $minutes = (int) WorkOrder::query()->where('service_request_id', $request->id)->sum('duration_minutes');
        try {
            IntegrationOutbox::query()->create([
                'tenant_id' => $request->tenant_id, 'provider' => self::SYSTEM, 'kind' => 'service_feedback', 'dedupe_key' => 'service:'.$request->id, 'status' => 'pending', 'next_attempt_at' => now(),
                'payload' => [
                    'contact_id' => ExternalReference::query()->where(['system' => self::SYSTEM, 'entity_type' => 'organization', 'entity_id' => $request->organization_id])->value('external_id'),
                    'reference' => $request->reference(), 'serial_number' => $device?->serial_number, 'completed_on' => ($request->closed_at ?? now())->toDateString(), 'work_minutes' => $minutes,
                ],
            ]);
        } catch (UniqueConstraintViolationException) {
            // schon vorgemerkt
        }
    }

    /** Fällige Rückmeldungen senden; bei Fehlern später erneut, nach der letzten Wiederholung als „fehlgeschlagen“ sichtbar. @return array{sent: int, failed: int} */
    public function flushOutbox(bool $includeFailed = false): array
    {
        $sent = $failed = 0;
        $cfg = (array) config('integrations.bizzify');
        if (! $this->active()) {
            return ['sent' => 0, 'failed' => 0];
        }
        $q = IntegrationOutbox::query()->where('provider', self::SYSTEM)->orderBy('created_at');
        $includeFailed ? $q->whereIn('status', ['pending', 'failed']) : $q->where('status', 'pending')->where('next_attempt_at', '<=', now());
        foreach ($q->get() as $o) {
            try {
                $this->client->sendServiceFeedback($o->payload);
                $o->forceFill(['status' => 'sent', 'sent_at' => now(), 'attempts' => $o->attempts + 1, 'error' => null])->save();
                $sent++;
            } catch (BizzifyUnavailable $e) {
                $n = $o->attempts + 1;
                $o->forceFill(['attempts' => $n, 'error' => mb_substr($e->getMessage(), 0, 120), 'status' => $n >= (int) $cfg['outbox_max_attempts'] ? 'failed' : 'pending',
                    'next_attempt_at' => now()->addMinutes((int) ($cfg['outbox_backoff_minutes'][$n - 1] ?? end($cfg['outbox_backoff_minutes'])))])->save();
                $failed++;
            }
        }
        IntegrationConfig::query()->where('provider', self::SYSTEM)->update(['last_status' => $failed > 0 ? 'failed' : 'ok', 'last_checked_at' => now()]);

        return ['sent' => $sent, 'failed' => $failed];
    }

    /** @return array<int, array<string, mixed>> */
    public function outbox(): array
    {
        $this->requireAvailable();

        return IntegrationOutbox::query()->where('provider', self::SYSTEM)->orderByDesc('created_at')->limit(100)->get()
            ->map(fn ($o) => ['id' => $o->id, 'kind' => $o->kind, 'reference' => $o->payload['reference'] ?? null, 'status' => $o->status, 'attempts' => $o->attempts, 'error' => $o->error, 'next_attempt_at' => $o->next_attempt_at?->toIso8601String(), 'sent_at' => $o->sent_at?->toIso8601String()])->all();
    }

    private function requireAvailable(): void
    {
        if (! $this->availableFor($this->context->tenantId())) {
            throw new HttpException(404, __('integrations.unavailable'));
        }
    }

    private function requireActive(): void
    {
        $this->requireAvailable();
        if (! $this->active()) {
            throw new HttpException(409, __('integrations.disabled'));
        }
    }

    /** @template T @param  \Closure(): T  $fn @return T */
    private function guard(\Closure $fn): mixed
    {
        try {
            return $fn();
        } catch (BizzifyUnavailable) {
            IntegrationConfig::query()->where('provider', self::SYSTEM)->update(['last_status' => 'failed', 'last_checked_at' => now()]);
            throw new HttpException(503, __('integrations.unreachable'));
        }
    }
}
