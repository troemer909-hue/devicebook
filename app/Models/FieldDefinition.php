<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Enums\FieldType;
use App\Enums\Visibility;
use App\Tenancy\BelongsToTenantOrGlobal;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Felddefinition einer Typversion. Nur im Entwurf änderbar; Löschen entfernt sie endgültig (der Versionsstand bleibt im Protokoll). */
class FieldDefinition extends Model
{
    use BelongsToTenantOrGlobal, HasContentLanguage, HasUuids, LogsChanges;

    protected $fillable = [
        'tenant_id', 'device_type_version_id', 'field_group_id', 'key', 'type', 'label', 'description', 'unit', 'required', 'searchable', 'filterable',
        'visibility', 'sort_order', 'options', 'rules', 'link_device_type_id',
    ];

    protected function casts(): array
    {
        return [
            'type' => FieldType::class, 'visibility' => Visibility::class, 'required' => 'bool', 'searchable' => 'bool', 'filterable' => 'bool',
            'options' => 'array', 'rules' => 'array',
        ];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(DeviceTypeVersion::class, 'device_type_version_id');
    }

    public function isGlobal(): bool
    {
        return $this->tenant_id === null;
    }

    /** Feld wird in der Index-Tabelle geführt (filter- oder durchsuchbar). */
    public function isIndexed(): bool
    {
        return $this->filterable || $this->searchable;
    }

    /** @return string[] Werte der Auswahlliste */
    public function optionValues(): array
    {
        return array_map(fn ($o) => (string) $o['value'], $this->options ?? []);
    }
}
