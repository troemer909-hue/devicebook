<?php

namespace App\Actions\Catalog;

use App\Enums\ReleaseStatus;
use App\Models\DeviceCategory;
use App\Models\DeviceType;
use App\Models\DeviceTypeVersion;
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

    /** Inhalte einer Version in eine neue Entwurfsversion übernehmen (Gruppen; Felder und Fristenregeln ergänzen DB-037 und DB-042). */
    private function copyVersionContent(DeviceTypeVersion $from, DeviceTypeVersion $to): void
    {
        foreach (FieldGroup::query()->where('device_type_version_id', $from->id)->orderBy('sort_order')->get() as $group) {
            FieldGroup::query()->create([
                'tenant_id' => $to->tenant_id, 'device_type_version_id' => $to->id, 'name' => $group->name, 'sort_order' => $group->sort_order,
                'content_language' => $group->content_language,
            ]);
        }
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
