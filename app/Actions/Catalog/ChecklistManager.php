<?php

namespace App\Actions\Catalog;

use App\Enums\ChecklistItemType;
use App\Enums\ReleaseStatus;
use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\ChecklistVersion;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Versionierte Checklisten (Konzept 10). Eine Version ist ein Entwurf, bis sie freigegeben wird; danach sind Version und Punkte unveränderlich,
 * Änderungen entstehen als neue Version (höchstens ein Entwurf). Messwertpunkte brauchen Einheit, Sollwert und eine Sollwertquelle.
 * Durchführungen (DB-065) referenzieren genau eine freigegebene Version.
 */
class ChecklistManager
{
    public function __construct(private readonly TenantContext $context) {}

    /** @param  array<string, mixed>  $data */
    public function create(array $data): Checklist
    {
        $this->assertScope($data['device_type_id'], $data['device_model_id'] ?? null);
        $this->assertNameFree($data['device_type_id'], $data['device_model_id'] ?? null, $data['name']);
        $items = $this->normalizeAll($data['items'] ?? []);
        unset($data['items']);

        return DB::transaction(function () use ($data, $items) {
            $list = Checklist::query()->create([...$data, 'tenant_id' => $this->context->tenantId()]);
            $version = $this->createVersion($list, 1);
            $this->writeItems($version, $items);

            return $list->refresh();
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(Checklist $list, array $data): Checklist
    {
        if (isset($data['name'])) {
            $this->assertNameFree($list->device_type_id, $list->device_model_id, $data['name'], $list->id);
        }
        $list->update($data);

        return $list;
    }

    public function delete(Checklist $list): void
    {
        // Massenlöschung: der Schutz einzelner Versionen gilt nicht für die ganze Checkliste. Durchführungen (DB-065) verweisen per
        // Fremdschlüssel (restrict) auf Versionen; eine bereits durchgeführte Checkliste lässt sich daher nicht löschen.
        DB::transaction(function () use ($list) {
            $ids = ChecklistVersion::query()->where('checklist_id', $list->id)->pluck('id');
            ChecklistItem::query()->whereIn('checklist_version_id', $ids)->delete();
            ChecklistVersion::query()->whereIn('id', $ids)->delete();
            $list->delete();
        });
    }

    public function deriveVersion(Checklist $list): ChecklistVersion
    {
        if (ChecklistVersion::query()->where('checklist_id', $list->id)->where('status', ReleaseStatus::Draft->value)->exists()) {
            throw ValidationException::withMessages(['id' => __('checklists.draft_exists')]);
        }
        $q = ChecklistVersion::query()->where('checklist_id', $list->id);
        $base = (clone $q)->where('status', ReleaseStatus::Approved->value)->orderByDesc('version')->first()
            ?? (clone $q)->where('status', '!=', ReleaseStatus::Withdrawn->value)->orderByDesc('version')->first()
            ?? (clone $q)->orderByDesc('version')->first();

        return DB::transaction(function () use ($list, $base) {
            $version = $this->createVersion($list, (int) ChecklistVersion::query()->where('checklist_id', $list->id)->max('version') + 1);
            if ($base) {
                $this->writeItems($version, $base->items->map(fn (ChecklistItem $i) => $i->only(ChecklistItem::FIELDS))->all());
            }

            return $version->refresh();
        });
    }

    /** @param  array<int, array<string, mixed>>  $items  vollständige Punktliste (ersetzt die bisherige) */
    public function setItems(ChecklistVersion $version, array $items): ChecklistVersion
    {
        $this->assertDraft($version);
        $items = $this->normalizeAll($items);
        DB::transaction(function () use ($version, $items) {
            ChecklistItem::query()->where('checklist_version_id', $version->id)->delete();
            $this->writeItems($version, $items);
        });

        return $version->refresh()->load('items');
    }

    public function updateVersion(ChecklistVersion $version, array $data): ChecklistVersion
    {
        $this->assertDraft($version);
        $version->update(array_intersect_key($data, ['notes' => 1]));

        return $version->refresh();
    }

    public function approve(ChecklistVersion $version, User $by): ChecklistVersion
    {
        $this->assertDraft($version);
        $items = $version->items->map(fn (ChecklistItem $i) => $i->only(ChecklistItem::FIELDS))->all();
        if ($items === []) {
            throw ValidationException::withMessages(['items' => __('checklists.items_required')]);
        }
        $this->normalizeAll($items); // erneute Prüfung (Quelle der Sollwerte usw.)
        $version->status = ReleaseStatus::Approved;
        $version->approved_by_user_id = $by->id;
        $version->approved_by_name = $by->name;
        $version->approved_at = now();
        $version->save();

        return $version->load('items');
    }

    public function withdraw(ChecklistVersion $version): ChecklistVersion
    {
        if ($version->status === ReleaseStatus::Withdrawn) {
            throw ValidationException::withMessages(['id' => __('checklists.already_withdrawn')]);
        }
        $version->status = ReleaseStatus::Withdrawn;
        $version->withdrawn_at = now();
        $version->save();

        return $version;
    }

    public function deleteVersion(ChecklistVersion $version): void
    {
        $this->assertDraft($version);
        DB::transaction(function () use ($version) {
            ChecklistItem::query()->where('checklist_version_id', $version->id)->delete();
            $version->delete();
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    public function normalizeAll(array $items): array
    {
        $out = [];
        $errors = [];
        $keys = [];
        foreach (array_values($items) as $i => $item) {
            try {
                $out[] = $this->normalize($item);
            } catch (ValidationException $e) {
                foreach ($e->errors() as $field => $messages) {
                    $errors["items.$i.$field"] = $messages;
                }
            }
            $key = (string) ($item['key'] ?? '');
            if (isset($keys[$key])) {
                $errors["items.$i.key"] = [__('checklists.key_taken')];
            }
            $keys[$key] = true;
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function normalize(array $item): array
    {
        $item = array_merge(array_fill_keys(ChecklistItem::FIELDS, null), array_intersect_key($item, array_flip(ChecklistItem::FIELDS)));
        $item['required'] = (bool) $item['required'];
        foreach (['unit', 'source_kind', 'source_text', 'help_text'] as $f) {
            $item[$f] = is_string($item[$f]) && trim($item[$f]) !== '' ? trim($item[$f]) : null;
        }
        $e = [];
        $type = $item['type'] instanceof ChecklistItemType ? $item['type'] : ChecklistItemType::tryFrom((string) $item['type']);
        if (! $type) {
            throw ValidationException::withMessages(['type' => [__('checklists.type_unknown')]]);
        }
        $item['type'] = $type->value;
        if ($type === ChecklistItemType::Measurement) {
            $nominal = $item['target_nominal'] === null || $item['target_nominal'] === '' ? null : (float) $item['target_nominal'];
            $min = $item['target_min'] === null || $item['target_min'] === '' ? null : (float) $item['target_min'];
            $max = $item['target_max'] === null || $item['target_max'] === '' ? null : (float) $item['target_max'];
            if ($item['unit'] === null) {
                $e['unit'] = [__('checklists.unit_required')];
            }
            if ($nominal === null && $min === null && $max === null) {
                $e['target_nominal'] = [__('checklists.target_required')];
            }
            if ($min !== null && $max !== null && $min > $max) {
                $e['target_min'] = [__('checklists.target_range')];
            }
            foreach (['target_min' => $min, 'target_max' => $max] as $f => $v) {
                if ($nominal !== null && $v !== null && (($f === 'target_min' && $nominal < $v) || ($f === 'target_max' && $nominal > $v))) {
                    $e[$f] = [__('checklists.target_nominal_outside')];
                }
            }
            if ($item['source_kind'] === null || $item['source_text'] === null || ! in_array($item['source_kind'], ['manufacturer', 'standard', 'internal'], true)) {
                $e['source_text'] = [__('checklists.source_required')];
            }
            $item['target_nominal'] = $nominal;
            $item['target_min'] = $min;
            $item['target_max'] = $max;
        } else {
            foreach (['unit', 'target_nominal', 'target_min', 'target_max', 'source_kind', 'source_text'] as $f) {
                $item[$f] = null;
            }
        }
        if ($e !== []) {
            throw ValidationException::withMessages($e);
        }

        return $item;
    }

    /** @param  array<int, array<string, mixed>>  $items  bereits normalisiert */
    private function writeItems(ChecklistVersion $version, array $items): void
    {
        foreach (array_values($items) as $i => $item) {
            ChecklistItem::query()->create([...$item, 'tenant_id' => $version->tenant_id, 'checklist_version_id' => $version->id, 'sort_order' => $i + 1, 'content_language' => $version->content_language->value]);
        }
    }

    private function createVersion(Checklist $list, int $number): ChecklistVersion
    {
        return ChecklistVersion::query()->create(['tenant_id' => $list->tenant_id, 'checklist_id' => $list->id, 'version' => $number])->refresh();
    }

    private function assertDraft(ChecklistVersion $version): void
    {
        if (! $version->isDraft()) {
            throw ValidationException::withMessages(['id' => __('checklists.version_locked')]);
        }
    }

    private function assertScope(string $typeId, ?string $modelId): void
    {
        if (! DeviceType::query()->whereKey($typeId)->exists()) {
            throw ValidationException::withMessages(['device_type_id' => __('checklists.reference_unknown')]);
        }
        if ($modelId && ! DeviceModel::query()->whereKey($modelId)->where('device_type_id', $typeId)->exists()) {
            throw ValidationException::withMessages(['device_model_id' => __('checklists.reference_unknown')]);
        }
    }

    private function assertNameFree(string $typeId, ?string $modelId, string $name, mixed $exceptId = null): void
    {
        $taken = Checklist::query()->where('device_type_id', $typeId)->where('device_model_id', $modelId)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['name' => __('checklists.name_taken')]);
        }
    }
}
