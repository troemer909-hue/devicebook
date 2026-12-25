<?php

namespace App\Actions\Catalog;

use App\Enums\FieldType;
use App\Enums\ReleaseStatus;
use App\Models\DeviceCategory;
use App\Models\DeviceType;
use App\Models\DeviceTypeVersion;
use App\Models\FieldDefinition;
use App\Models\FieldGroup;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gerätetypen und ihre Versionen (Konzept 6.2). Eine Version ist ein Entwurf, bis sie freigegeben wird; danach ist sie unveränderlich.
 * Änderungen entstehen als neue Version (höchstens ein Entwurf je Typ). Felder und Fristenregeln folgen in DB-037 und DB-042
 * und werden dort beim Ableiten einer Version mitkopiert (siehe copyVersionContent).
 */
class DeviceTypeManager
{
    public function __construct(private readonly TenantContext $context) {}

    /** @param  array<string, mixed>  $data */
    public function create(array $data): DeviceType
    {
        $this->assertCategory($data['category_id'] ?? null);
        $this->assertNameFree($data['name']);

        return DB::transaction(function () use ($data) {
            $type = DeviceType::query()->create([...$data, 'tenant_id' => $this->context->tenantId()]);
            $this->createVersion($type, 1);

            return $type->refresh();
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(DeviceType $type, array $data): DeviceType
    {
        $this->assertCategory($data['category_id'] ?? null);
        if (isset($data['name'])) {
            $this->assertNameFree($data['name'], $type->id);
        }
        $type->update($data);

        return $type;
    }

    /** Löscht den Typ samt Versionen. Spätere Module (Geräte) ergänzen eine Sperre, solange Geräte den Typ nutzen. */
    public function delete(DeviceType $type): void
    {
        DB::transaction(function () use ($type) {
            $versionIds = DeviceTypeVersion::query()->where('device_type_id', $type->id)->pluck('id');
            FieldDefinition::query()->whereIn('device_type_version_id', $versionIds)->delete();
            FieldGroup::query()->whereIn('device_type_version_id', $versionIds)->delete();
            DeviceTypeVersion::query()->whereIn('id', $versionIds)->delete(); // Massenlöschung: der Schutz einzelner Versionen gilt nicht für den ganzen Typ
            $type->delete();
        });
    }

    /** Mandanteneigene Kopie eines (globalen oder eigenen) Typs; sie beginnt mit der zuletzt freigegebenen Version als Entwurf. */
    public function copy(DeviceType $source): DeviceType
    {
        $tenantId = $this->context->tenantId();
        $name = $source->name;
        if ($source->tenant_id === null) {
            if (DeviceType::query()->where('tenant_id', $tenantId)->where('derived_from_id', $source->id)->exists()) {
                throw ValidationException::withMessages(['id' => __('catalog.already_copied')]);
            }
        } else {
            $name = __('catalog.copy_suffix', ['name' => $source->name]);
            for ($i = 2; DeviceType::query()->where('tenant_id', $tenantId)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists(); $i++) {
                $name = __('catalog.copy_suffix', ['name' => $source->name]).' '.$i;
            }
        }
        $this->assertNameFree($name);

        return DB::transaction(function () use ($source, $tenantId, $name) {
            $copy = $source->replicate(['id', 'tenant_id', 'derived_from_id', 'created_at', 'updated_at', 'deleted_at']);
            $copy->tenant_id = $tenantId;
            $copy->derived_from_id = $source->id;
            $copy->name = $name;
            $copy->save();
            $base = $this->baseVersion($source);
            $this->createVersion($copy, 1, $base);

            return $copy->refresh();
        });
    }

    /** Neue Version als Entwurf, abgeleitet von der letzten Version. */
    public function deriveVersion(DeviceType $type): DeviceTypeVersion
    {
        if (DeviceTypeVersion::query()->where('device_type_id', $type->id)->where('status', ReleaseStatus::Draft->value)->exists()) {
            throw ValidationException::withMessages(['id' => __('catalog.draft_exists')]);
        }
        $next = (int) DeviceTypeVersion::query()->withTrashed()->where('device_type_id', $type->id)->max('version') + 1;

        return DB::transaction(fn () => $this->createVersion($type, $next, $this->baseVersion($type)));
    }

    /** @param  array<string, mixed>  $data */
    public function updateVersion(DeviceTypeVersion $version, array $data): DeviceTypeVersion
    {
        $this->assertDraft($version);
        $version->update($data);

        return $version;
    }

    public function approve(DeviceTypeVersion $version, User $by): DeviceTypeVersion
    {
        $this->assertDraft($version);
        $version->status = ReleaseStatus::Approved;
        $version->approved_by_user_id = $by->id;
        $version->approved_by_name = $by->name;
        $version->approved_at = now();
        // Die Freigabe selbst ist die einzige zulässige Änderung an einem Entwurf, danach ist die Version gesperrt
        $version->save();

        return $version;
    }

    public function withdraw(DeviceTypeVersion $version): DeviceTypeVersion
    {
        if ($version->status === ReleaseStatus::Withdrawn) {
            throw ValidationException::withMessages(['id' => __('catalog.already_withdrawn')]);
        }
        $version->status = ReleaseStatus::Withdrawn;
        $version->withdrawn_at = now();
        $version->save();

        return $version;
    }

    public function deleteVersion(DeviceTypeVersion $version): void
    {
        $this->assertDraft($version);
        DB::transaction(function () use ($version) {
            FieldDefinition::query()->where('device_type_version_id', $version->id)->delete();
            FieldGroup::query()->where('device_type_version_id', $version->id)->delete();
            $version->delete();
        });
    }

    /** @param  array<string, mixed>  $data */
    public function addGroup(DeviceTypeVersion $version, array $data): FieldGroup
    {
        $this->assertDraft($version);
        $data['sort_order'] ??= (int) FieldGroup::query()->where('device_type_version_id', $version->id)->max('sort_order') + 1;

        return FieldGroup::query()->create([...$data, 'tenant_id' => $version->tenant_id, 'device_type_version_id' => $version->id])->refresh();
    }

    /** @param  array<string, mixed>  $data */
    public function updateGroup(FieldGroup $group, array $data): FieldGroup
    {
        $this->assertDraft($group->version);
        $group->update($data);

        return $group;
    }

    public function deleteGroup(FieldGroup $group): void
    {
        $this->assertDraft($group->version);
        $group->delete();
    }

    private function baseVersion(DeviceType $type): ?DeviceTypeVersion
    {
        $versions = DeviceTypeVersion::query()->where('device_type_id', $type->id);

        return (clone $versions)->where('status', ReleaseStatus::Approved->value)->orderByDesc('version')->first()
            ?? (clone $versions)->where('status', '!=', ReleaseStatus::Withdrawn->value)->orderByDesc('version')->first();
    }

    private function createVersion(DeviceType $type, int $number, ?DeviceTypeVersion $base = null): DeviceTypeVersion
    {
        $version = DeviceTypeVersion::query()->create([
            'tenant_id' => $type->tenant_id === null ? null : $this->context->tenantId(),
            'device_type_id' => $type->id,
            'version' => $number,
            'source' => $base?->source,
            'notes' => $base?->notes,
        ]);
        if ($base) {
            $this->copyVersionContent($base, $version);
        }

        return $version->refresh();
    }

    /** Inhalte einer Version in eine neue Entwurfsversion übernehmen: Gruppen und Felder (Fristenregeln ergänzt DB-042). */
    private function copyVersionContent(DeviceTypeVersion $from, DeviceTypeVersion $to): void
    {
        $map = [];
        foreach (FieldGroup::query()->where('device_type_version_id', $from->id)->orderBy('sort_order')->get() as $group) {
            $map[$group->id] = FieldGroup::query()->create([
                'tenant_id' => $to->tenant_id, 'device_type_version_id' => $to->id, 'name' => $group->name, 'sort_order' => $group->sort_order,
                'content_language' => $group->content_language,
            ])->id;
        }
        foreach (FieldDefinition::query()->where('device_type_version_id', $from->id)->get() as $field) {
            $copy = $field->replicate(['id', 'created_at', 'updated_at']);
            $copy->tenant_id = $to->tenant_id;
            $copy->device_type_version_id = $to->id;
            $copy->field_group_id = $field->field_group_id ? ($map[$field->field_group_id] ?? null) : null;
            $copy->save();
        }
    }

    /** @param  array<string, mixed>  $data */
    public function addField(DeviceTypeVersion $version, array $data): FieldDefinition
    {
        $this->assertDraft($version);
        if (FieldDefinition::query()->where('device_type_version_id', $version->id)->where('key', $data['key'])->exists()) {
            throw ValidationException::withMessages(['key' => __('catalog.key_taken')]);
        }
        $data = $this->checkField($version, $data);
        $data['sort_order'] ??= (int) FieldDefinition::query()->where('device_type_version_id', $version->id)->max('sort_order') + 1;

        return FieldDefinition::query()->create([...$data, 'tenant_id' => $version->tenant_id, 'device_type_version_id' => $version->id])->refresh();
    }

    /** @param  array<string, mixed>  $data */
    public function updateField(FieldDefinition $field, array $data): FieldDefinition
    {
        $version = $field->version;
        $this->assertDraft($version);
        $field->update($this->checkField($version, $data, $field));

        return $field->refresh();
    }

    public function deleteField(FieldDefinition $field): void
    {
        $this->assertDraft($field->version);
        $field->delete();
    }

    /**
     * Prüft die Zusammenstellung eines Feldes (Typ, Auswahlwerte, Regeln, Gruppe) und bereinigt nicht passende Angaben.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function checkField(DeviceTypeVersion $version, array $data, ?FieldDefinition $existing = null): array
    {
        $type = $data['type'] ?? $existing?->type->value;
        $type = $type instanceof FieldType ? $type : FieldType::from($type);
        $options = array_key_exists('options', $data) ? $data['options'] : $existing?->options;
        $rules = array_key_exists('rules', $data) ? $data['rules'] : $existing?->rules;

        if ($type->hasOptions()) {
            $values = array_map(fn ($o) => (string) $o['value'], $options ?? []);
            if ($values === []) {
                throw ValidationException::withMessages(['options' => __('catalog.options_required')]);
            }
            if (count($values) !== count(array_unique($values))) {
                throw ValidationException::withMessages(['options' => __('catalog.options_duplicate')]);
            }
            $data['options'] = array_values($options);
        } else {
            $data['options'] = null;
        }

        $rules = array_intersect_key($rules ?? [], array_flip($type->ruleKeys()));
        foreach ([['min', 'max'], ['min_length', 'max_length'], ['min_items', 'max_items']] as [$lo, $hi]) {
            if (isset($rules[$lo], $rules[$hi]) && $rules[$lo] > $rules[$hi]) {
                throw ValidationException::withMessages(['rules' => __('catalog.rules_range')]);
            }
        }
        foreach (['min', 'max'] as $bound) {
            if (isset($rules[$bound])) {
                $isDate = (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $rules[$bound]);
                if ($isDate !== ($type === FieldType::Date)) {
                    throw ValidationException::withMessages(["rules.$bound" => __('catalog.rules_range')]);
                }
                $rules[$bound] = $isDate ? $rules[$bound] : $rules[$bound] + 0;
            }
        }
        if (isset($rules['min'], $rules['max']) && $rules['min'] > $rules['max']) {
            throw ValidationException::withMessages(['rules' => __('catalog.rules_range')]);
        }
        $data['rules'] = $rules === [] ? null : $rules;

        if (! empty($data['field_group_id']) && ! FieldGroup::query()->whereKey($data['field_group_id'])->where('device_type_version_id', $version->id)->exists()) {
            throw ValidationException::withMessages(['field_group_id' => __('catalog.reference_unknown')]);
        }
        if ($type === FieldType::Link) {
            if (! empty($data['link_device_type_id']) && ! DeviceType::query()->whereKey($data['link_device_type_id'])->exists()) {
                throw ValidationException::withMessages(['link_device_type_id' => __('catalog.reference_unknown')]);
            }
        } else {
            $data['link_device_type_id'] = null;
        }
        if (isset($data['type'])) {
            $data['type'] = $type->value;
        }

        return $data;
    }

    private function assertDraft(DeviceTypeVersion $version): void
    {
        if (! $version->isDraft()) {
            throw ValidationException::withMessages(['id' => __('catalog.version_locked')]);
        }
    }

    private function assertCategory(?string $id): void
    {
        if ($id !== null && ! DeviceCategory::query()->whereKey($id)->exists()) {
            throw ValidationException::withMessages(['category_id' => __('catalog.reference_unknown')]);
        }
    }

    private function assertNameFree(string $name, mixed $exceptId = null): void
    {
        $taken = DeviceType::query()->where('tenant_id', $this->context->tenantId())->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['name' => __('catalog.name_taken')]);
        }
    }
}
