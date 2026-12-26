<?php

namespace App\Http\Resources;

use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Organization */
class OrganizationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type->value,
            'default_locale' => $this->default_locale?->value,
            'effective_locale' => $this->effectiveLocale()->value,
            'ended_at' => $this->ended_at?->toIso8601String(),
            'erase_after' => $this->erase_after?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
