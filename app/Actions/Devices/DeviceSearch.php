<?php

namespace App\Actions\Devices;

use App\Models\Device;
use App\Models\DeviceFieldIndex;
use App\Models\DeviceTypeVersion;
use App\Models\FieldDefinition;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/** Suche und Filter der Geräteliste: feste Felder und dynamische Felder über den Index (ADR 0001). */
class DeviceSearch
{
    private const SORTS = ['name', 'serial_number', 'inventory_number', 'created_at', 'commissioned_on'];

    /** @param  array<string, mixed>  $f */
    public function paginate(User $user, array $f): LengthAwarePaginator
    {
        $query = Device::query()->visibleTo($user)->with(['site', 'organization', 'type', 'manufacturer', 'model']);
        foreach (['organization_id', 'site_id', 'room_id', 'department_id', 'device_type_id', 'manufacturer_id', 'device_model_id', 'operating_status'] as $column) {
            if (! empty($f[$column])) {
                $query->whereIn($column, (array) $f[$column]);
            }
        }
        if (isset($f['incomplete'])) {
            $query->where('incomplete', filter_var($f['incomplete'], FILTER_VALIDATE_BOOLEAN));
        }
        match ($f['decommissioned'] ?? 'exclude') {
            'only' => $query->whereNotNull('decommissioned_on'),
            'include' => null,
            default => $query->whereNull('decommissioned_on'),
        };
        if (($f['q'] ?? '') !== '') {
            $this->text($query, (string) $f['q']);
        }
        foreach ((array) ($f['fields'] ?? []) as $key => $condition) {
            $this->dynamic($query, (string) $f['device_type_id'] ?? '', (string) $key, $condition);
        }
        $sort = in_array($f['sort'] ?? '', self::SORTS, true) ? $f['sort'] : 'name';
        $query->orderBy($sort, ($f['direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc')->orderBy('id');

        return $query->paginate(min(max((int) ($f['per_page'] ?? 25), 1), 100));
    }

    private function text(Builder $query, string $q): void
    {
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q).'%';
        $query->where(function (Builder $w) use ($like) {
            $w->whereRaw("name LIKE ? ESCAPE '!'", [$like])->orWhereRaw("serial_number LIKE ? ESCAPE '!'", [$like])->orWhereRaw("inventory_number LIKE ? ESCAPE '!'", [$like])
                ->orWhereIn('id', DeviceFieldIndex::query()->whereRaw("v_str LIKE ? ESCAPE '!'", [$like])->whereIn('field_id', FieldDefinition::query()->where('searchable', true)->select('id'))->select('device_id'));
        });
    }

    /** @param  mixed  $condition  Wert (gleich) oder ['min' => …, 'max' => …] */
    private function dynamic(Builder $query, string $typeId, string $key, mixed $condition): void
    {
        $fieldIds = FieldDefinition::query()->where('key', $key)->where('filterable', true)
            ->whereIn('device_type_version_id', DeviceTypeVersion::query()->where('device_type_id', $typeId)->select('id'))->get();
        if ($fieldIds->isEmpty()) {
            $query->whereRaw('1 = 0');

            return;
        }
        $column = $fieldIds->first()->type->indexColumn();
        $index = DeviceFieldIndex::query()->whereIn('field_id', $fieldIds->pluck('id'));
        if (is_array($condition) && (isset($condition['min']) || isset($condition['max']))) {
            isset($condition['min']) && $index->where($column, '>=', $condition['min']);
            isset($condition['max']) && $index->where($column, '<=', $condition['max']);
        } else {
            $index->whereIn($column, array_map(fn ($v) => $column === 'v_num' ? $v + 0 : (string) $v, (array) $condition));
        }
        $query->whereIn('id', $index->select('device_id'));
    }
}
