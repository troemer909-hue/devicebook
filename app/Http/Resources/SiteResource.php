<?php

namespace App\Http\Resources;

use App\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Site */
class SiteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'name' => $this->name,
            'code' => $this->code,
            'street' => $this->street,
            'postal_code' => $this->postal_code,
            'city' => $this->city,
            'country' => $this->country,
            'timezone' => $this->timezone,
            'holiday_calendar' => $this->holiday_calendar,
            'content_language' => $this->contentLanguage()->value,
            'responsibles' => $this->whenLoaded('responsibles', fn () => $this->responsibles->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
