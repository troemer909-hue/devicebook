<?php

namespace App\Actions\Catalog;

use App\Models\Brand;
use App\Models\DeviceCategory;
use App\Models\Manufacturer;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Hersteller, Marken und Kategorien. Der Zugriff läuft über die Basisschicht: sichtbar sind globale und eigene Einträge.
 * Globale Einträge bleiben unverändert; Mandanten leiten eine Kopie ab, die dann das Original in der eigenen Sicht ersetzt.
 */
class CatalogManager
{
    public function __construct(private readonly TenantContext $context) {}

    /** Alle sichtbaren Einträge; ein globaler Eintrag, von dem der Mandant eine Kopie abgeleitet hat, entfällt. */
    public function visible(string $class): Builder
    {
        /** @var class-string<Model> $class */
        return $class::query()->whereNotIn('id', $class::query()->whereNotNull('derived_from_id')->select('derived_from_id'));
    }

    /** @param  array<string, mixed>  $data */
    public function create(string $class, array $data): Model
    {
        $data = $this->checkReferences($class, $data);
        $this->assertNameFree($class, $data['name']);

        return $class::query()->create([...$data, 'tenant_id' => $this->context->tenantId()])->refresh();
    }

    /** @param  array<string, mixed>  $data */
    public function update(Model $entry, array $data): Model
    {
        $data = $this->checkReferences($entry::class, $data, $entry);
        if (isset($data['name'])) {
            $this->assertNameFree($entry::class, $data['name'], $entry->getKey());
        }
        $entry->update($data);

        return $entry;
    }

    public function delete(Model $entry): void
    {
        $inUse = match (true) {
            $entry instanceof Manufacturer => Brand::query()->where('manufacturer_id', $entry->id)->exists(),
            $entry instanceof DeviceCategory => DeviceCategory::query()->where('parent_id', $entry->id)->exists(),
            default => false,
        };
        if ($inUse) {
            throw ValidationException::withMessages(['id' => __('catalog.in_use')]);
        }
        $entry->delete();
    }

    /** Leitet eine mandanteneigene Kopie ab. Bei Herstellern werden die Marken des Originals mitkopiert. */
    public function copy(Model $source): Model
    {
        $tenantId = $this->context->tenantId();
        $name = $source->name;
        if ($source->tenant_id === null) {
            $already = $source::class::query()->where('tenant_id', $tenantId)->where('derived_from_id', $source->getKey())->exists();
            if ($already) {
                throw ValidationException::withMessages(['id' => __('catalog.already_copied')]);
            }
        } else {
            // Kopie eines eigenen Eintrags: Name mit Zusatz, damit er eindeutig bleibt
            $name = __('catalog.copy_suffix', ['name' => $source->name]);
            for ($i = 2; $source::class::query()->where('tenant_id', $tenantId)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists(); $i++) {
                $name = __('catalog.copy_suffix', ['name' => $source->name]).' '.$i;
            }
        }
        $this->assertNameFree($source::class, $name);

        return DB::transaction(function () use ($source, $tenantId, $name) {
            $copy = $source->replicate(['id', 'tenant_id', 'derived_from_id', 'created_at', 'updated_at', 'deleted_at']);
            $copy->tenant_id = $tenantId;
            $copy->name = $name;
            $copy->derived_from_id = $source->getKey();
            $copy->save();
            if ($source instanceof Manufacturer) {
                foreach (Brand::query()->where('manufacturer_id', $source->id)->get() as $brand) {
                    $b = $brand->replicate(['id', 'tenant_id', 'derived_from_id', 'created_at', 'updated_at', 'deleted_at']);
                    $b->tenant_id = $tenantId;
                    $b->manufacturer_id = $copy->id;
                    $b->derived_from_id = $brand->id;
                    $b->save();
                }
            }

            return $copy->refresh();
        });
    }

    /** @return array<string, mixed> */
    private function checkReferences(string $class, array $data, ?Model $entry = null): array
    {
        if ($class === Brand::class && isset($data['manufacturer_id']) && ! Manufacturer::query()->whereKey($data['manufacturer_id'])->exists()) {
            throw ValidationException::withMessages(['manufacturer_id' => __('catalog.reference_unknown')]);
        }
        if ($class === DeviceCategory::class && ! empty($data['parent_id'])) {
            $parent = DeviceCategory::query()->find($data['parent_id']) ?? throw ValidationException::withMessages(['parent_id' => __('catalog.reference_unknown')]);
            for ($node = $parent; $node && $entry; $node = $node->parent_id ? DeviceCategory::query()->find($node->parent_id) : null) {
                if ($node->id === $entry->getKey()) {
                    throw ValidationException::withMessages(['parent_id' => __('catalog.cycle')]);
                }
            }
        }

        return $data;
    }

    /** Der Name ist innerhalb der Einträge des Mandanten eindeutig (Groß-/Kleinschreibung egal); globale Namen dürfen Kopien tragen. */
    private function assertNameFree(string $class, string $name, mixed $exceptId = null): void
    {
        $taken = $class::query()->where('tenant_id', $this->context->tenantId())->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['name' => __('catalog.name_taken')]);
        }
    }
}
