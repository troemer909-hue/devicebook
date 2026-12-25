<?php

namespace App\Actions\Catalog;

use App\Enums\IntervalType;
use App\Enums\ReleaseStatus;
use App\Models\DeadlineRequirement;
use App\Models\DeadlineRuleVersion;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fristenanforderungen mit versionierten Regeln (Konzept 6.3). Eine Regel ist ohne Quelle nicht speicherbar; nach der Freigabe ist die
 * Version unveränderlich, Änderungen entstehen als neue Version (höchstens ein Entwurf). Die Berechnung folgt in DB-043.
 */
class DeadlineRuleManager
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * @param  array<string, mixed>  $data  Anforderung samt erster Regel unter „rule“
     */
    public function create(array $data): DeadlineRequirement
    {
        $rule = $data['rule'];
        unset($data['rule']);
        $this->assertScope($data['device_type_id'], $data['device_model_id'] ?? null);
        $this->assertNameFree($data['device_type_id'], $data['device_model_id'] ?? null, $data['name']);
        $rule = $this->complete($rule);

        return DB::transaction(function () use ($data, $rule) {
            $req = DeadlineRequirement::query()->create([...$data, 'tenant_id' => $this->context->tenantId()]);
            $this->createVersion($req, 1, $rule);

            return $req->refresh();
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(DeadlineRequirement $req, array $data): DeadlineRequirement
    {
        if (isset($data['name'])) {
            $this->assertNameFree($req->device_type_id, $req->device_model_id, $data['name'], $req->id);
        }
        $req->update($data);

        return $req;
    }

    public function delete(DeadlineRequirement $req): void
    {
        DB::transaction(function () use ($req) {
            DeadlineRuleVersion::query()->where('deadline_requirement_id', $req->id)->delete(); // Massenlöschung: Schutz einzelner Versionen gilt nicht für die ganze Anforderung
            $req->delete();
        });
    }

    public function copy(DeadlineRequirement $source): DeadlineRequirement
    {
        $tenantId = $this->context->tenantId();
        $name = $source->name;
        if ($source->tenant_id === null) {
            if (DeadlineRequirement::query()->where('tenant_id', $tenantId)->where('derived_from_id', $source->id)->exists()) {
                throw ValidationException::withMessages(['id' => __('catalog.already_copied')]);
            }
        } else {
            $name = __('catalog.copy_suffix', ['name' => $source->name]);
            for ($i = 2; $this->nameTaken($source->device_type_id, $source->device_model_id, $name); $i++) {
                $name = __('catalog.copy_suffix', ['name' => $source->name]).' '.$i;
            }
        }
        $this->assertNameFree($source->device_type_id, $source->device_model_id, $name);

        return DB::transaction(function () use ($source, $tenantId, $name) {
            $copy = $source->replicate(['id', 'tenant_id', 'derived_from_id', 'created_at', 'updated_at', 'deleted_at']);
            $copy->tenant_id = $tenantId;
            $copy->derived_from_id = $source->id;
            $copy->name = $name;
            $copy->save();
            $base = $this->baseVersion($source);
            if ($base) {
                $this->createVersion($copy, 1, $base->only(DeadlineRuleVersion::RULE_FIELDS));
            }

            return $copy->refresh();
        });
    }

    public function deriveVersion(DeadlineRequirement $req): DeadlineRuleVersion
    {
        if (DeadlineRuleVersion::query()->where('deadline_requirement_id', $req->id)->where('status', ReleaseStatus::Draft->value)->exists()) {
            throw ValidationException::withMessages(['id' => __('catalog.draft_exists')]);
        }
        $base = $this->baseVersion($req);
        $next = (int) DeadlineRuleVersion::query()->withTrashed()->where('deadline_requirement_id', $req->id)->max('version') + 1;

        return $this->createVersion($req, $next, $base ? $base->only(DeadlineRuleVersion::RULE_FIELDS) : []);
    }

    /** @param  array<string, mixed>  $data */
    public function updateVersion(DeadlineRuleVersion $version, array $data): DeadlineRuleVersion
    {
        $this->assertDraft($version);
        $merged = $this->complete([...$version->only(DeadlineRuleVersion::RULE_FIELDS), ...$data]);
        $version->update($merged);

        return $version->refresh();
    }

    public function approve(DeadlineRuleVersion $version, User $by): DeadlineRuleVersion
    {
        $this->assertDraft($version);
        $this->complete($version->only(DeadlineRuleVersion::RULE_FIELDS));
        $version->status = ReleaseStatus::Approved;
        $version->approved_by_user_id = $by->id;
        $version->approved_by_name = $by->name;
        $version->approved_at = now();
        $version->save();

        return $version;
    }

    public function withdraw(DeadlineRuleVersion $version): DeadlineRuleVersion
    {
        if ($version->status === ReleaseStatus::Withdrawn) {
            throw ValidationException::withMessages(['id' => __('catalog.already_withdrawn')]);
        }
        $version->status = ReleaseStatus::Withdrawn;
        $version->withdrawn_at = now();
        $version->save();

        return $version;
    }

    public function deleteVersion(DeadlineRuleVersion $version): void
    {
        $this->assertDraft($version);
        $version->delete();
    }

    /**
     * Regelinhalt prüfen und normalisieren: Quelle ist Pflicht, Angaben müssen zur Intervallart passen.
     *
     * @param  array<string, mixed>  $rule
     * @return array<string, mixed>
     */
    public function complete(array $rule): array
    {
        $rule = array_merge(array_fill_keys(DeadlineRuleVersion::RULE_FIELDS, null), ['reference' => 'last_done', 'warn_days' => 30, 'country' => 'DE'], array_filter($rule, fn ($v) => $v !== null && $v !== ''));
        $e = [];
        $type = $rule['interval_type'] instanceof IntervalType ? $rule['interval_type'] : IntervalType::tryFrom((string) $rule['interval_type']);
        if (! $type) {
            $e['interval_type'] = __('catalog.rule_interval_required');
        } else {
            $rule['interval_type'] = $type->value;
            if ($type->usesTime()) {
                if (empty($rule['time_value']) || empty($rule['time_unit'])) {
                    $e['time_value'] = __('catalog.rule_time_required');
                }
            } else {
                $rule['time_value'] = $rule['time_unit'] = null;
            }
            if ($type->usesCounter()) {
                if (empty($rule['counter_field_key']) || empty($rule['counter_interval'])) {
                    $e['counter_interval'] = __('catalog.rule_counter_required');
                }
            } else {
                $rule['counter_field_key'] = $rule['counter_interval'] = $rule['warn_counter'] = null;
            }
            if ($type === IntervalType::Counter && $rule['reference'] === 'fixed_grid') {
                $e['reference'] = __('catalog.rule_grid_needs_time');
            }
        }
        if (empty($rule['source_kind']) || empty($rule['source_text']) || trim((string) $rule['source_text']) === '') {
            $e['source_text'] = __('catalog.rule_source_required');
        }
        if (! empty($rule['tolerance_value'])) {
            if (empty($rule['tolerance_unit'])) {
                $e['tolerance_unit'] = __('catalog.rule_tolerance_unit');
            }
            if (empty($rule['tolerance_source'])) {
                $e['tolerance_source'] = __('catalog.rule_tolerance_source');
            }
        } else {
            $rule['tolerance_value'] = $rule['tolerance_unit'] = $rule['tolerance_source'] = null;
        }
        if (! in_array($rule['country'], config('tenant.countries', ['DE']), true)) {
            $e['country'] = __('catalog.rule_country');
        }
        if ($e !== []) {
            throw ValidationException::withMessages(array_map(fn ($m) => [$m], $e));
        }

        return $rule;
    }

    /** @param  array<string, mixed>  $rule */
    private function createVersion(DeadlineRequirement $req, int $number, array $rule): DeadlineRuleVersion
    {
        $rule = $rule === [] ? [] : $rule;

        return DeadlineRuleVersion::query()->create([
            ...$rule, 'tenant_id' => $req->tenant_id === null ? null : $this->context->tenantId(), 'deadline_requirement_id' => $req->id, 'version' => $number,
        ])->refresh();
    }

    private function baseVersion(DeadlineRequirement $req): ?DeadlineRuleVersion
    {
        $q = DeadlineRuleVersion::query()->where('deadline_requirement_id', $req->id);

        return (clone $q)->where('status', ReleaseStatus::Approved->value)->orderByDesc('version')->first()
            ?? (clone $q)->where('status', '!=', ReleaseStatus::Withdrawn->value)->orderByDesc('version')->first();
    }

    private function assertDraft(DeadlineRuleVersion $version): void
    {
        if (! $version->isDraft()) {
            throw ValidationException::withMessages(['id' => __('catalog.version_locked')]);
        }
    }

    private function assertScope(string $typeId, ?string $modelId): void
    {
        if (! DeviceType::query()->whereKey($typeId)->exists()) {
            throw ValidationException::withMessages(['device_type_id' => __('catalog.reference_unknown')]);
        }
        if ($modelId && ! DeviceModel::query()->whereKey($modelId)->where('device_type_id', $typeId)->exists()) {
            throw ValidationException::withMessages(['device_model_id' => __('catalog.reference_unknown')]);
        }
    }

    private function nameTaken(string $typeId, ?string $modelId, string $name, mixed $exceptId = null): bool
    {
        return DeadlineRequirement::query()->where('tenant_id', $this->context->tenantId())->where('device_type_id', $typeId)->where('device_model_id', $modelId)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->exists();
    }

    private function assertNameFree(string $typeId, ?string $modelId, string $name, mixed $exceptId = null): void
    {
        if ($this->nameTaken($typeId, $modelId, $name, $exceptId)) {
            throw ValidationException::withMessages(['name' => __('catalog.name_taken')]);
        }
    }
}
