<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Einweisung an einem Gerät. Personenbezogen: Einweiser und Teilnehmer; sie stehen nie im Änderungsprotokoll und werden nach Frist anonymisiert. */
class Training extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasContentLanguage, HasUuids, LogsChanges;

    protected $fillable = ['tenant_id', 'organization_id', 'device_id', 'trained_on', 'topic', 'trainer_name', 'notes', 'content_language', 'anonymized_at', 'created_by'];

    /** @var string[] */
    protected array $auditExclude = ['trainer_name'];

    protected function casts(): array
    {
        return ['trained_on' => 'date:Y-m-d', 'anonymized_at' => 'datetime'];
    }

    public function participants(): HasMany
    {
        return $this->hasMany(TrainingParticipant::class)->orderBy('name');
    }

    public function isAnonymized(): bool
    {
        return $this->anonymized_at !== null;
    }
}
