<?php

namespace App\Actions\Catalog;

use App\Catalog\FieldValidator;
use App\Enums\ReleaseStatus;
use App\Models\Brand;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use App\Models\DeviceTypeVersion;
use App\Models\Manufacturer;
use App\Models\ModelDocument;
use App\Models\ModelRevision;
use App\Models\ModelVariant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gerätemodelle mit Varianten, Revisionen und Herstellerdokumenten (Konzept 6.1). Eine Revision ist ein Entwurf, bis sie freigegeben wird;
 * danach ist sie unveränderlich. Änderungen entstehen als neue Revision (höchstens ein Entwurf je Modell). Geräte verweisen später auf die
 * Revision, mit der sie erfasst wurden (DB-047); eine neue Revision ändert sie daher nicht.
 */
class ModelManager
{
    public function __construct(private readonly TenantContext $context, private readonly FieldValidator $fields) {}

    /** @param  array<string, mixed>  $data */
    public function create(array $data): DeviceModel
    {
        $this->assertReferences($data);
        $this->assertNameFree($data['manufacturer_id'], $data['name']);

        return DB::transaction(function () use ($data) {
            $model = DeviceModel::query()->create([...$data, 'tenant_id' => $this->context->tenantId()]);
            $latest = DeviceTypeVersion::query()->where('device_type_id', $model->device_type_id)->where('status', ReleaseStatus::Approved->value)->orderByDesc('version')->first();
            $this->createRevision($model, 1, null, $latest?->id);

            return $model->refresh();
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(DeviceModel $model, array $data): DeviceModel
    {
        if (array_key_exists('brand_id', $data)) {
            $this->assertReferences(['manufacturer_id' => $model->manufacturer_id, 'brand_id' => $data['brand_id']]);
        }
        if (isset($data['name'])) {
            $this->assertNameFree($model->manufacturer_id, $data['name'], $model->id);
        }
        $model->update($data);

        return $model;
    }

    public function delete(DeviceModel $model): void
    {
        DB::transaction(function () use ($model) {
            $revisionIds = ModelRevision::query()->where('device_model_id', $model->id)->pluck('id');
            ModelDocument::query()->whereIn('model_revision_id', $revisionIds)->delete();
            ModelRevision::query()->whereIn('id', $revisionIds)->delete(); // Massenlöschung: der Schutz einzelner Revisionen gilt nicht für das ganze Modell
            ModelVariant::query()->where('device_model_id', $model->id)->delete();
            $model->delete();
        });
    }

    public function copy(DeviceModel $source): DeviceModel
    {
        $tenantId = $this->context->tenantId();
        $name = $source->name;
        if ($source->tenant_id === null) {
            if (DeviceModel::query()->where('tenant_id', $tenantId)->where('derived_from_id', $source->id)->exists()) {
                throw ValidationException::withMessages(['id' => __('catalog.already_copied')]);
            }
        } else {
            $name = __('catalog.copy_suffix', ['name' => $source->name]);
            for ($i = 2; DeviceModel::query()->where('tenant_id', $tenantId)->where('manufacturer_id', $source->manufacturer_id)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists(); $i++) {
                $name = __('catalog.copy_suffix', ['name' => $source->name]).' '.$i;
            }
        }
        $this->assertNameFree($source->manufacturer_id, $name);

        return DB::transaction(function () use ($source, $tenantId, $name) {
            $copy = $source->replicate(['id', 'tenant_id', 'derived_from_id', 'created_at', 'updated_at', 'deleted_at']);
            $copy->tenant_id = $tenantId;
            $copy->derived_from_id = $source->id;
            $copy->name = $name;
            $copy->save();
            foreach (ModelVariant::query()->where('device_model_id', $source->id)->get() as $variant) {
                $v = $variant->replicate(['id', 'tenant_id', 'created_at', 'updated_at', 'deleted_at']);
                $v->tenant_id = $tenantId;
                $v->device_model_id = $copy->id;
                $v->save();
            }
            $this->createRevision($copy, 1, $this->baseRevision($source));

            return $copy->refresh();
        });
    }

    public function deriveRevision(DeviceModel $model): ModelRevision
    {
        if (ModelRevision::query()->where('device_model_id', $model->id)->where('status', ReleaseStatus::Draft->value)->exists()) {
            throw ValidationException::withMessages(['id' => __('catalog.draft_exists')]);
        }
        $next = (int) ModelRevision::query()->withTrashed()->where('device_model_id', $model->id)->max('revision') + 1;

        return DB::transaction(fn () => $this->createRevision($model, $next, $this->baseRevision($model)));
    }

    /** @param  array<string, mixed>  $data */
    public function updateRevision(ModelRevision $revision, array $data): ModelRevision
    {
        $this->assertDraft($revision);
        $model = $revision->model;
        $versionId = array_key_exists('device_type_version_id', $data) ? $data['device_type_version_id'] : $revision->device_type_version_id;
        if (array_key_exists('device_type_version_id', $data) && $versionId !== null) {
            $version = DeviceTypeVersion::query()->find($versionId);
            if (! $version || $version->device_type_id !== $model->device_type_id) {
                throw ValidationException::withMessages(['device_type_version_id' => __('catalog.version_mismatch')]);
            }
        }
        $from = $data['valid_from'] ?? $revision->valid_from?->toDateString();
        $until = $data['valid_until'] ?? $revision->valid_until?->toDateString();
        if ($from && $until && $until < $from) {
            throw ValidationException::withMessages(['valid_until' => __('catalog.scope_range')]);
        }
        if (array_key_exists('technical_data', $data) || array_key_exists('device_type_version_id', $data)) {
            $data['technical_data'] = $this->cleanTechnicalData($versionId, array_key_exists('technical_data', $data) ? ($data['technical_data'] ?? []) : ($revision->technical_data ?? []));
        }
        $revision->update($data);

        return $revision->refresh();
    }

    public function approve(ModelRevision $revision, User $by): ModelRevision
    {
        $this->assertDraft($revision);
        $version = $revision->device_type_version_id ? DeviceTypeVersion::query()->find($revision->device_type_version_id) : null;
        if (! $version || $version->status !== ReleaseStatus::Approved) {
            throw ValidationException::withMessages(['device_type_version_id' => __('catalog.type_version_required')]);
        }
        $revision->status = ReleaseStatus::Approved;
        $revision->approved_by_user_id = $by->id;
        $revision->approved_by_name = $by->name;
        $revision->approved_at = now();
        $revision->save();

        return $revision;
    }

    public function withdraw(ModelRevision $revision): ModelRevision
    {
        if ($revision->status === ReleaseStatus::Withdrawn) {
            throw ValidationException::withMessages(['id' => __('catalog.already_withdrawn')]);
        }
        $revision->status = ReleaseStatus::Withdrawn;
        $revision->withdrawn_at = now();
        $revision->save();

        return $revision;
    }

    public function deleteRevision(ModelRevision $revision): void
    {
        $this->assertDraft($revision);
        DB::transaction(function () use ($revision) {
            ModelDocument::query()->where('model_revision_id', $revision->id)->delete();
            $revision->delete();
        });
    }

    /** @param  array<string, mixed>  $data */
    public function addDocument(ModelRevision $revision, array $data): ModelDocument
    {
        $this->assertDraft($revision);

        return ModelDocument::query()->create([...$data, 'tenant_id' => $revision->tenant_id, 'model_revision_id' => $revision->id])->refresh();
    }

    /** @param  array<string, mixed>  $data */
    public function updateDocument(ModelDocument $document, array $data): ModelDocument
    {
        $this->assertDraft($document->revision);
        $document->update($data);

        return $document;
    }

    public function deleteDocument(ModelDocument $document): void
    {
        $this->assertDraft($document->revision);
        $document->delete();
    }

    /** @param  array<string, mixed>  $data */
    public function addVariant(DeviceModel $model, array $data): ModelVariant
    {
        return ModelVariant::query()->create([...$data, 'tenant_id' => $model->tenant_id === null ? null : $this->context->tenantId(), 'device_model_id' => $model->id])->refresh();
    }

    private function baseRevision(DeviceModel $model): ?ModelRevision
    {
        $q = ModelRevision::query()->where('device_model_id', $model->id);

        return (clone $q)->where('status', ReleaseStatus::Approved->value)->orderByDesc('revision')->first()
            ?? (clone $q)->where('status', '!=', ReleaseStatus::Withdrawn->value)->orderByDesc('revision')->first();
    }

    private function createRevision(DeviceModel $model, int $number, ?ModelRevision $base = null, ?string $typeVersionId = null): ModelRevision
    {
        $revision = ModelRevision::query()->create([
            'tenant_id' => $model->tenant_id === null ? null : $this->context->tenantId(),
            'device_model_id' => $model->id,
            'revision' => $number,
            'device_type_version_id' => $base?->device_type_version_id ?? $typeVersionId,
            'valid_from' => $base?->valid_from, 'valid_until' => $base?->valid_until, 'serial_from' => $base?->serial_from, 'serial_to' => $base?->serial_to,
            'scope_note' => $base?->scope_note, 'technical_data' => $base?->technical_data, 'template_ids' => $base?->template_ids,
            'source' => $base?->source, 'notes' => $base?->notes,
        ]);
        if ($base) {
            foreach (ModelDocument::query()->where('model_revision_id', $base->id)->get() as $doc) {
                $d = $doc->replicate(['id', 'created_at', 'updated_at']);
                $d->tenant_id = $revision->tenant_id;
                $d->model_revision_id = $revision->id;
                $d->save();
            }
        }

        return $revision->refresh();
    }

    /**
     * Technische Daten gegen die zugeordnete Typversion prüfen (ohne Pflichtprüfung: eine Revision darf unvollständig sein).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    private function cleanTechnicalData(?string $versionId, array $data): ?array
    {
        if ($data === []) {
            return null;
        }
        $version = $versionId ? DeviceTypeVersion::query()->find($versionId) : null;
        if (! $version) {
            throw ValidationException::withMessages(['technical_data' => __('catalog.type_version_required')]);
        }
        try {
            return $this->fields->validate($version, $data, false) ?: null;
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => [preg_replace('/^values\./', 'technical_data.', $k) => $m])->all());
        }
    }

    private function assertDraft(ModelRevision $revision): void
    {
        if (! $revision->isDraft()) {
            throw ValidationException::withMessages(['id' => __('catalog.revision_locked')]);
        }
    }

    /** @param  array<string, mixed>  $data */
    private function assertReferences(array $data): void
    {
        if (isset($data['manufacturer_id']) && ! Manufacturer::query()->whereKey($data['manufacturer_id'])->exists()) {
            throw ValidationException::withMessages(['manufacturer_id' => __('catalog.reference_unknown')]);
        }
        if (! empty($data['brand_id']) && ! Brand::query()->whereKey($data['brand_id'])->where('manufacturer_id', $data['manufacturer_id'] ?? null)->exists()) {
            throw ValidationException::withMessages(['brand_id' => __('catalog.reference_unknown')]);
        }
        if (isset($data['device_type_id']) && ! DeviceType::query()->whereKey($data['device_type_id'])->exists()) {
            throw ValidationException::withMessages(['device_type_id' => __('catalog.reference_unknown')]);
        }
    }

    private function assertNameFree(string $manufacturerId, string $name, mixed $exceptId = null): void
    {
        $taken = DeviceModel::query()->where('tenant_id', $this->context->tenantId())->where('manufacturer_id', $manufacturerId)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['name' => __('catalog.name_taken')]);
        }
    }
}
