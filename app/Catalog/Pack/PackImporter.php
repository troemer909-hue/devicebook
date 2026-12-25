<?php

namespace App\Catalog\Pack;

use App\Actions\Catalog\DeadlineRuleManager;
use App\Catalog\FieldValidator;
use App\Enums\FieldType;
use App\Enums\ReleaseStatus;
use App\Models\Brand;
use App\Models\CatalogPackEntry;
use App\Models\DeadlineRequirement;
use App\Models\DeadlineRuleVersion;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use App\Models\DeviceTypeVersion;
use App\Models\FieldDefinition;
use App\Models\FieldGroup;
use App\Models\Manufacturer;
use App\Models\ModelDocument;
use App\Models\ModelRevision;
use App\Models\ModelVariant;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Importiert ein Katalogpaket (Herstellerpaket, z. B. ALVI) als Entwurf in den globalen Katalog (Konzept 6.1, DB-046).
 *
 * - Jeder Eintrag hat einen stabilen Schlüssel; die Zuordnung steht in catalog_pack_entries. Ein zweiter Lauf legt nichts doppelt an.
 * - Alles entsteht im Status „Entwurf“. Ein Eintrag, der nicht mehr Entwurf ist (freigegeben), wird nie überschrieben: Eine Änderung im Paket
 *   wird als „gesperrt“ gemeldet und muss über eine neue Version/Revision eingepflegt werden.
 * - Pflicht ist eine dokumentierte Quelle (Art, Angabe, Datum) für Typen, Modelle und Fristenregeln. Ohne Quelle wird nichts importiert.
 * - Probelauf: gleiche Verarbeitung in einer Transaktion, die zurückgerollt wird.
 */
class PackImporter
{
    private const SOURCE_KINDS = ['manufacturer', 'contract', 'standard', 'internal'];

    /** @var array<string, string> */
    private array $ids = [];

    private PackReport $report;

    private string $packId = '';

    private ?string $packVersion = null;

    public function __construct(private readonly TenantContext $context, private readonly FieldValidator $fields, private readonly DeadlineRuleManager $rules) {}

    /** @param  array<string, mixed>  $pack */
    public function import(array $pack, bool $dryRun = false): PackReport
    {
        $this->report = new PackReport;
        $this->ids = [];
        $errors = $this->validate($pack);
        if ($errors !== []) {
            $this->report->errors = $errors;

            return $this->report;
        }
        $this->packId = $pack['pack']['id'];
        $this->packVersion = $pack['pack']['version'] ?? null;

        try {
            $this->context->runAsSystem('catalog.pack_import', function () use ($pack, $dryRun) {
                DB::beginTransaction();
                try {
                    $this->run($pack);
                    if ($dryRun || ! $this->report->ok()) {
                        DB::rollBack();
                    } else {
                        DB::commit();
                    }
                } catch (Throwable $e) {
                    DB::rollBack();
                    throw $e;
                }
            });
        } catch (ValidationException $e) {
            $this->report->errors[] = collect($e->errors())->flatten()->implode(' ');
        } catch (RuntimeException $e) {
            $this->report->errors[] = $e->getMessage();
        }

        return $this->report;
    }

    /** @param  array<string, mixed>  $pack */
    private function run(array $pack): void
    {
        foreach ($pack['manufacturers'] ?? [] as $e) {
            $data = ['name' => $e['name'], 'country' => $e['country'] ?? null, 'website' => $e['website'] ?? null];
            $this->upsert('manufacturer', $e, fn () => Manufacturer::query()->create(['tenant_id' => null, ...$data]), fn ($m) => $m->update($data),
                fn () => Manufacturer::query()->whereNull('tenant_id')->whereRaw('LOWER(name) = ?', [mb_strtolower($e['name'])])->exists());
        }
        foreach ($pack['brands'] ?? [] as $e) {
            $mid = $this->ref('manufacturer', $e['manufacturer']);
            $this->upsert('brand', $e, fn () => Brand::query()->create(['tenant_id' => null, 'manufacturer_id' => $mid, 'name' => $e['name']]), fn ($b) => $b->update(['name' => $e['name']]), fn () => false);
        }
        foreach ($pack['device_types'] ?? [] as $e) {
            $this->upsert('device_type', $e, fn () => $this->createType($e), fn ($t) => $this->updateType($t, $e),
                fn () => DeviceType::query()->whereNull('tenant_id')->whereRaw('LOWER(name) = ?', [mb_strtolower($e['name'])])->exists());
        }
        foreach ($pack['models'] ?? [] as $e) {
            $this->upsert('model', $e, fn () => $this->createModel($e), fn ($m) => $this->updateModel($m, $e), fn () => false);
        }
        foreach ($pack['deadline_requirements'] ?? [] as $e) {
            $this->upsert('requirement', $e, fn () => $this->createRequirement($e), fn ($r) => $this->updateRequirement($r, $e), fn () => false);
        }
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  callable(): Model  $create
     * @param  callable(Model): ?bool  $update  gibt false zurück, wenn der Datensatz gesperrt ist
     * @param  callable(): bool  $nameTaken
     */
    private function upsert(string $entity, array $entry, callable $create, callable $update, callable $nameTaken): void
    {
        $hash = hash('sha256', json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $map = CatalogPackEntry::query()->where(['pack_id' => $this->packId, 'entity' => $entity, 'entry_key' => $entry['key']])->first();
        if ($map === null) {
            if ($nameTaken()) {
                $this->report->errors[] = __('catalog.pack_name_conflict', ['entity' => $entity, 'key' => $entry['key']]);

                return;
            }
            $record = $create();
            CatalogPackEntry::query()->create(['pack_id' => $this->packId, 'entity' => $entity, 'entry_key' => $entry['key'], 'record_id' => $record->id, 'content_hash' => $hash, 'pack_version' => $this->packVersion]);
            $this->ids[$entity.':'.$entry['key']] = $record->id;
            $this->report->counts['created']++;

            return;
        }
        $this->ids[$entity.':'.$entry['key']] = $map->record_id;
        if ($map->content_hash === $hash) {
            $this->report->counts['unchanged']++;

            return;
        }
        $class = ['manufacturer' => Manufacturer::class, 'brand' => Brand::class, 'device_type' => DeviceType::class, 'model' => DeviceModel::class, 'requirement' => DeadlineRequirement::class][$entity];
        $record = $class::query()->find($map->record_id);
        if ($record === null || $update($record) === false) {
            $this->report->counts['locked']++;
            $this->report->warnings[] = __('catalog.pack_locked', ['entity' => $entity, 'key' => $entry['key']]);

            return;
        }
        $map->update(['content_hash' => $hash, 'pack_version' => $this->packVersion]);
        $this->report->counts['updated']++;
    }

    /** @param  array<string, mixed>  $e */
    private function createType(array $e): DeviceType
    {
        $type = DeviceType::query()->create(['tenant_id' => null, 'name' => $e['name'], 'description' => $e['description'] ?? null]);
        $version = DeviceTypeVersion::query()->create(['tenant_id' => null, 'device_type_id' => $type->id, 'version' => 1, 'source' => $this->source($e['source'])]);
        $this->writeFields($version, $e);

        return $type;
    }

    /** @param  array<string, mixed>  $e */
    private function updateType(DeviceType $type, array $e): ?bool
    {
        $version = DeviceTypeVersion::query()->where('device_type_id', $type->id)->orderBy('version')->first();
        if ($version === null || ! $version->isDraft()) {
            return false;
        }
        $type->update(['name' => $e['name'], 'description' => $e['description'] ?? null]);
        $version->update(['source' => $this->source($e['source'])]);
        FieldDefinition::query()->where('device_type_version_id', $version->id)->delete();
        FieldGroup::query()->where('device_type_version_id', $version->id)->delete();
        $this->writeFields($version, $e);

        return true;
    }

    /** @param  array<string, mixed>  $e */
    private function writeFields(DeviceTypeVersion $version, array $e): void
    {
        $groups = [];
        foreach ($e['groups'] ?? [] as $i => $g) {
            $groups[$g['key']] = FieldGroup::query()->create(['tenant_id' => null, 'device_type_version_id' => $version->id, 'name' => $g['name'], 'sort_order' => $i + 1])->id;
        }
        foreach ($e['fields'] ?? [] as $i => $f) {
            FieldDefinition::query()->create([
                'tenant_id' => null, 'device_type_version_id' => $version->id, 'field_group_id' => isset($f['group']) ? ($groups[$f['group']] ?? throw new RuntimeException(__('catalog.pack_unknown_ref', ['key' => $f['group']]))) : null,
                'key' => $f['key'], 'type' => $f['type'], 'label' => $f['label'], 'description' => $f['description'] ?? null, 'unit' => $f['unit'] ?? null,
                'required' => $f['required'] ?? false, 'searchable' => $f['searchable'] ?? false, 'filterable' => $f['filterable'] ?? false, 'visibility' => $f['visibility'] ?? 'customer_visible',
                'sort_order' => $i + 1, 'options' => $f['options'] ?? null, 'rules' => $f['rules'] ?? null,
            ]);
        }
    }

    /** @param  array<string, mixed>  $e */
    private function createModel(array $e): DeviceModel
    {
        $model = DeviceModel::query()->create([
            'tenant_id' => null, 'manufacturer_id' => $this->ref('manufacturer', $e['manufacturer']), 'brand_id' => isset($e['brand']) ? $this->ref('brand', $e['brand']) : null,
            'device_type_id' => $this->ref('device_type', $e['device_type']), 'name' => $e['name'], 'article_number' => $e['article_number'] ?? null, 'description' => $e['description'] ?? null,
        ]);
        $this->writeModel($model, $e);

        return $model;
    }

    /** @param  array<string, mixed>  $e */
    private function updateModel(DeviceModel $model, array $e): ?bool
    {
        $rev = ModelRevision::query()->where('device_model_id', $model->id)->orderBy('revision')->first();
        if ($rev === null || $rev->status !== ReleaseStatus::Draft) {
            return false;
        }
        $model->update(['name' => $e['name'], 'article_number' => $e['article_number'] ?? null, 'description' => $e['description'] ?? null]);
        ModelDocument::query()->where('model_revision_id', $rev->id)->delete();
        ModelRevision::query()->whereKey($rev->id)->delete(); // Massenlöschung des Entwurfs
        ModelVariant::query()->where('device_model_id', $model->id)->delete();
        $this->writeModel($model, $e);

        return true;
    }

    /** @param  array<string, mixed>  $e */
    private function writeModel(DeviceModel $model, array $e): void
    {
        foreach ($e['variants'] ?? [] as $v) {
            ModelVariant::query()->create(['tenant_id' => null, 'device_model_id' => $model->id, 'name' => $v['name'], 'article_number' => $v['article_number'] ?? null, 'notes' => $v['notes'] ?? null]);
        }
        $r = $e['revision'];
        $version = DeviceTypeVersion::query()->where('device_type_id', $model->device_type_id)->orderByDesc('version')->first();
        $data = $r['technical_data'] ?? [];
        if ($data !== [] && $version) {
            $data = $this->fields->validate($version, $data, false);
        }
        $rev = ModelRevision::query()->create([
            'tenant_id' => null, 'device_model_id' => $model->id, 'revision' => (int) ModelRevision::query()->withTrashed()->where('device_model_id', $model->id)->max('revision') + 1,
            'device_type_version_id' => $version?->id, 'valid_from' => $r['valid_from'] ?? null, 'valid_until' => $r['valid_until'] ?? null, 'serial_from' => $r['serial_from'] ?? null,
            'serial_to' => $r['serial_to'] ?? null, 'scope_note' => $r['scope_note'] ?? null, 'technical_data' => $data ?: null, 'source' => $this->source($r['source']), 'notes' => $r['notes'] ?? null,
        ]);
        foreach ($r['documents'] ?? [] as $d) {
            ModelDocument::query()->create(['tenant_id' => null, 'model_revision_id' => $rev->id, 'kind' => $d['kind'], 'title' => $d['title'], 'reference' => $d['reference'] ?? null, 'language' => $d['language'] ?? null, 'version_label' => $d['version_label'] ?? null]);
        }
    }

    /** @param  array<string, mixed>  $e */
    private function createRequirement(array $e): DeadlineRequirement
    {
        $req = DeadlineRequirement::query()->create([
            'tenant_id' => null, 'device_type_id' => $this->ref('device_type', $e['device_type']), 'device_model_id' => isset($e['model']) ? $this->ref('model', $e['model']) : null,
            'kind' => $e['kind'], 'name' => $e['name'], 'description' => $e['description'] ?? null,
        ]);
        DeadlineRuleVersion::query()->create([...$this->rule($e), 'tenant_id' => null, 'deadline_requirement_id' => $req->id, 'version' => 1]);

        return $req;
    }

    /** @param  array<string, mixed>  $e */
    private function updateRequirement(DeadlineRequirement $req, array $e): ?bool
    {
        $v = DeadlineRuleVersion::query()->where('deadline_requirement_id', $req->id)->orderBy('version')->first();
        if ($v === null || ! $v->isDraft()) {
            return false;
        }
        $req->update(['name' => $e['name'], 'description' => $e['description'] ?? null]);
        $v->update($this->rule($e));

        return true;
    }

    /**
     * @param  array<string, mixed>  $e
     * @return array<string, mixed>
     */
    private function rule(array $e): array
    {
        $rule = $e['rule'];
        $rule['source_kind'] = $e['source']['kind'];
        $rule['source_text'] = mb_substr($this->source($e['source']), 0, 255);
        $rule['country'] ??= 'DE';

        return $this->rules->complete($rule);
    }

    /** @param  array<string, mixed>  $s */
    private function source(array $s): string
    {
        return trim($s['text']).' ('.$s['kind'].', '.$s['date'].')';
    }

    private function ref(string $entity, string $key): string
    {
        return $this->ids[$entity.':'.$key] ?? throw new RuntimeException(__('catalog.pack_unknown_ref', ['key' => $key]));
    }

    /**
     * @param  array<string, mixed>  $pack
     * @return list<string>
     */
    private function validate(array $pack): array
    {
        $src = fn (string $p) => [$p => ['required', 'array'], "$p.kind" => ['required', Rule::in(self::SOURCE_KINDS)], "$p.text" => ['required', 'string', 'max:200'], "$p.date" => ['required', 'date_format:Y-m-d']];
        $rules = [
            'pack' => ['required', 'array'], 'pack.id' => ['required', 'regex:/^[a-z0-9_-]{2,60}$/'], 'pack.name' => ['required', 'string'], 'pack.version' => ['nullable', 'string', 'max:40'],
            'manufacturers.*.key' => ['required', 'string', 'max:80'], 'manufacturers.*.name' => ['required', 'string', 'max:160'],
            'brands.*.key' => ['required', 'string'], 'brands.*.manufacturer' => ['required', 'string'], 'brands.*.name' => ['required', 'string', 'max:160'],
            'device_types.*.key' => ['required', 'string'], 'device_types.*.name' => ['required', 'string', 'max:160'],
            'device_types.*.fields.*.key' => ['required', 'regex:/^[a-z][a-z0-9_]{0,59}$/'], 'device_types.*.fields.*.type' => ['required', Rule::enum(FieldType::class)], 'device_types.*.fields.*.label' => ['required', 'string', 'max:160'],
            'models.*.key' => ['required', 'string'], 'models.*.name' => ['required', 'string', 'max:160'], 'models.*.manufacturer' => ['required', 'string'], 'models.*.device_type' => ['required', 'string'],
            'models.*.revision' => ['required', 'array'], 'models.*.revision.documents.*.kind' => ['required', Rule::in(['manual', 'datasheet', 'service_manual', 'declaration', 'safety', 'other'])], 'models.*.revision.documents.*.title' => ['required', 'string'],
            'deadline_requirements.*.key' => ['required', 'string'], 'deadline_requirements.*.name' => ['required', 'string'], 'deadline_requirements.*.device_type' => ['required', 'string'],
            'deadline_requirements.*.kind' => ['required', Rule::in(DeadlineRequirement::KINDS)], 'deadline_requirements.*.rule' => ['required', 'array'],
        ];
        foreach (['device_types.*.source', 'models.*.revision.source', 'deadline_requirements.*.source'] as $p) {
            $rules += $src($p);
        }
        $v = Validator::make($pack, $rules);
        $errors = $v->fails() ? collect($v->errors()->messages())->map(fn ($m, $k) => $k.': '.$m[0])->values()->all() : [];
        $seen = [];
        foreach (['manufacturers', 'brands', 'device_types', 'models', 'deadline_requirements'] as $section) {
            foreach ($pack[$section] ?? [] as $e) {
                $key = is_array($e) ? ($e['key'] ?? '') : '';
                if (isset($seen[$section][$key])) {
                    $errors[] = $section.': '.__('catalog.pack_duplicate_key', ['key' => $key]);
                }
                $seen[$section][$key] = true;
            }
        }

        return $errors;
    }
}
