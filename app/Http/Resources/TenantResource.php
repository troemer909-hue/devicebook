<?php

namespace App\Http\Resources;

use App\Models\Tenant;
use App\Modules\LicenseService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Verwaltungsdaten eines Mandanten für die Plattformverwaltung. Bewusst ohne Benutzer, Kunden oder Geräte:
 * die Plattformverwaltung sieht keine Mandantendaten (Konzept 5.3).
 *
 * @mixin Tenant
 */
class TenantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $license = app(LicenseService::class)->state($this->id);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'default_locale' => $this->default_locale->value,
            'country' => $this->country,
            'status' => $this->status->value,
            'operating_mode' => $this->operating_mode->value,
            'created_at' => $this->created_at?->toIso8601String(),
            'license' => $license['plan'] === null ? null : [
                'plan' => $license['plan'],
                'valid' => $license['valid'],
                'expires_at' => $license['expires_at'],
                'features' => $license['features'],
            ],
        ];
    }
}
