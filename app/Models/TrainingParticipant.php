<?php

namespace App\Models;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Teilnehmer einer Einweisung (personenbezogen); ohne Änderungsprotokoll, Zugriff nur über die Einweisung. */
class TrainingParticipant extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'organization_id', 'training_id', 'name', 'role'];
}
