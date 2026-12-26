<?php

namespace App\Ai;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Models\ServiceMessage;
use App\Models\ServiceRequest;
use App\Models\TenantSetting;
use App\Models\Translation;
use App\Models\TranslationUsage;
use App\Models\User;
use App\Models\WorkOrder;
use App\Modules\LicenseService;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * KI-Übersetzung auf Anforderung (DB-095, Konzept 17.4.1). Es wird nie automatisch übersetzt: Jede Übersetzung ist eine ausdrückliche Anforderung für
 * genau einen Text. Das Original bleibt unverändert und maßgeblich. Ablauf: Freigaben prüfen → Zugriff auf den Text prüfen → Zwischenspeicher (je Text,
 * Fassung und Zielsprache) → Kontingent → Anbieter → speichern und verbuchen. Ein Fehler des Anbieters ändert nichts (kein Eintrag, kein Verbrauch).
 * In Protokoll und Verbrauch steht nie ein Textinhalt, nur Zeichenzahl und Sprachen.
 */
class TranslationManager
{
    /** Übersetzbare Quellen: Art → [Modell, Felder]. Sichtbarkeit folgt dem Vorgang, zu dem der Text gehört. */
    private const SOURCES = [
        'service_message' => [ServiceMessage::class, ['body']],
        'service_request' => [ServiceRequest::class, ['title', 'description']],
        'work_order' => [WorkOrder::class, ['work_done']],
    ];

    public function __construct(private readonly TranslationProvider $provider, private readonly LicenseService $licenses, private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    /** @return array{available: bool, licensed: bool, approved: bool, enabled: bool, usable: bool, consent_at: ?string, quota: int, used: int, notice_version: string} */
    public function state(string $tenantId): array
    {
        $cfg = (array) config('ai.translation');
        $licensed = in_array($cfg['feature'], $this->licenses->state($tenantId)['features'], true) && $this->licenses->state($tenantId)['valid'];
        $approved = (bool) $cfg['enabled'] && (bool) $cfg['privacy_approved'];
        $setting = (array) (TenantSetting::query()->where('key', 'ai_translation')->value('value') ?? []);
        $enabled = (bool) ($setting['enabled'] ?? false);

        return [
            'available' => $licensed && $approved, 'licensed' => $licensed, 'approved' => $approved, 'enabled' => $enabled, 'usable' => $licensed && $approved && $enabled,
            'consent_at' => $setting['consent_at'] ?? null, 'quota' => (int) $cfg['monthly_quota_chars'], 'used' => (int) (TranslationUsage::query()->where('month', now()->format('Y-m'))->value('chars') ?? 0),
            'notice_version' => (string) $cfg['consent_notice_version'],
        ];
    }

    /** Mandant schaltet die Funktion ein (mit ausdrücklicher Zustimmung) oder aus. */
    public function configure(User $user, bool $enabled, bool $consent): array
    {
        $tenantId = $this->context->tenantId();
        $s = $this->state($tenantId);
        if ($enabled) {
            if (! $s['licensed']) {
                throw ValidationException::withMessages(['enabled' => __('ai.not_licensed')]);
            }
            if (! $s['approved']) {
                throw ValidationException::withMessages(['enabled' => __('ai.not_approved')]);
            }
            if (! $consent) {
                throw ValidationException::withMessages(['consent' => __('ai.consent_required')]);
            }
        }
        $value = ['enabled' => $enabled] + ($enabled ? ['consent_by' => $user->id, 'consent_at' => now()->toIso8601String(), 'consent_version' => $s['notice_version']] : []);
        $exists = TenantSetting::query()->where('key', 'ai_translation')->exists();
        $exists ? TenantSetting::query()->where('key', 'ai_translation')->update(['value' => json_encode($value)]) : TenantSetting::query()->create(['tenant_id' => $tenantId, 'key' => 'ai_translation', 'value' => $value]);
        $this->audit->record(AuditEventType::AiTranslationConfigured, null, ['enabled' => $enabled, 'consent_version' => $enabled ? $s['notice_version'] : null], $user);

        return $this->state($tenantId);
    }

    /**
     * @return array{id: string, text: string, source_language: string, target_language: string, cached: bool, machine_translated: bool, provider: string, notice: string}
     */
    public function translate(User $user, string $sourceType, string $sourceId, string $field, string $target): array
    {
        $tenantId = $this->context->tenantId();
        $state = $this->state($tenantId);
        if (! $state['usable']) {
            throw new HttpException(403, __('ai.not_enabled'));
        }
        [$model, $text, $source, $request] = $this->resolve($user, $sourceType, $sourceId, $field);
        $from = (string) ($model->content_language->value ?? 'de');
        if (! in_array($target, (array) config('ai.translation.languages'), true) || $target === $from) {
            throw ValidationException::withMessages(['target_language' => __('ai.same_language')]);
        }
        if (mb_strlen($text) > (int) config('ai.translation.max_chars')) {
            throw ValidationException::withMessages(['field' => __('ai.too_long', ['max' => config('ai.translation.max_chars')])]);
        }
        $hash = hash('sha256', $from.'|'.$text);
        $cached = Translation::query()->where(['source_type' => $sourceType, 'source_id' => $sourceId, 'field' => $field, 'target_language' => $target, 'source_hash' => $hash])->first();
        if ($cached) {
            return $this->out($cached, true);
        }
        // Ein geänderter Originaltext entwertet ältere Übersetzungen dieses Feldes
        Translation::query()->where(['source_type' => $sourceType, 'source_id' => $sourceId, 'field' => $field, 'target_language' => $target])->where('source_hash', '!=', $hash)->delete();

        $month = now()->format('Y-m');
        $used = (int) (TranslationUsage::query()->where('month', $month)->value('chars') ?? 0);
        if ($used + mb_strlen($text) > $state['quota']) {
            throw new HttpException(429, __('ai.quota_exceeded'));
        }
        try {
            $translated = $this->provider->translate($text, $from, $target);
        } catch (TranslationFailed) {
            $this->usage($tenantId, $month, 0, 0, 1);
            $this->audit->record(AuditEventType::AiTranslationFailed, null, ['source' => $sourceType, 'target' => $target], $user);
            throw new HttpException(503, __('ai.provider_failed'));
        }
        try {
            $row = Translation::query()->create([
                'tenant_id' => $tenantId, 'organization_id' => $model->organization_id ?? null, 'source_type' => $sourceType, 'source_id' => $sourceId, 'field' => $field, 'source_hash' => $hash,
                'source_language' => $from, 'target_language' => $target, 'text' => $translated, 'provider' => $this->provider->name(), 'model' => $this->provider->model(), 'created_by' => $user->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            $row = Translation::query()->where(['source_type' => $sourceType, 'source_id' => $sourceId, 'field' => $field, 'target_language' => $target, 'source_hash' => $hash])->firstOrFail();
        }
        $this->usage($tenantId, $month, mb_strlen($text), 1, 0);
        $this->audit->record(AuditEventType::AiTranslationRequested, null, ['source' => $sourceType, 'field' => $field, 'from' => $from, 'to' => $target, 'chars' => mb_strlen($text)], $user);

        return $this->out($row, false);
    }

    /** @return array{0: Model, 1: string, 2: string, 3: ServiceRequest} */
    private function resolve(User $user, string $type, string $id, string $field): array
    {
        $def = self::SOURCES[$type] ?? null;
        if ($def === null || ! in_array($field, $def[1], true)) {
            throw ValidationException::withMessages(['source_type' => __('ai.source_unknown')]);
        }
        /** @var Model|null $model */
        $model = $def[0]::query()->find($id);
        $request = $model instanceof ServiceRequest ? $model : ($model ? ServiceRequest::query()->find($model->service_request_id) : null);
        // fehlende oder nicht sichtbare Quelle ist ununterscheidbar (404); Arbeitsberichte nur mit Zugriff auf interne Inhalte
        if (! $model || ! $request || ! Gate::forUser($user)->allows('view', $request) || (($type === 'work_order' || $model->getAttribute('visibility') === 'internal') && ! $user->hasPermission('content.view_internal'))) {
            throw new HttpException(404);
        }
        $text = trim((string) $model->getAttribute($field));
        if ($text === '') {
            throw ValidationException::withMessages(['field' => __('ai.text_empty')]);
        }

        return [$model, $text, $type, $request];
    }

    private function usage(string $tenantId, string $month, int $chars, int $requests, int $failures): void
    {
        $row = TranslationUsage::query()->firstOrCreate(['tenant_id' => $tenantId, 'month' => $month], ['chars' => 0, 'requests' => 0, 'failures' => 0]);
        TranslationUsage::query()->whereKey($row->id)->update(['chars' => $row->chars + $chars, 'requests' => $row->requests + $requests, 'failures' => $row->failures + $failures]);
    }

    /** @return array<string, mixed> */
    private function out(Translation $t, bool $cached): array
    {
        return ['id' => $t->id, 'text' => $t->text, 'source_language' => $t->source_language, 'target_language' => $t->target_language, 'cached' => $cached, 'machine_translated' => true, 'provider' => $t->provider, 'notice' => __('ai.machine_notice')];
    }
}
