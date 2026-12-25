<?php

namespace App\Models;

use App\Enums\Locale;
use App\Enums\OperatingMode;
use App\Enums\TenantStatus;
use App\Modules\ModuleManager;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Mandant = Serviceorganisation (harte Datengrenze, Konzept 4.1).
 * Der Mandant selbst ist nicht mandantengefiltert; er wird nur über die Plattformverwaltung angelegt.
 */
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = ['name', 'slug', 'default_locale', 'country', 'status', 'operating_mode'];

    protected static function booted(): void
    {
        // Betriebsart und Status wirken auf die Modulprüfung: Zwischenspeicher verwerfen
        static::saved(fn (Tenant $tenant) => app(ModuleManager::class)->forget($tenant->id));
    }

    protected function casts(): array
    {
        return [
            'default_locale' => Locale::class,
            'status' => TenantStatus::class,
            'operating_mode' => OperatingMode::class,
        ];
    }

    public function organizations(): HasMany
    {
        return $this->hasMany(Organization::class);
    }
}
