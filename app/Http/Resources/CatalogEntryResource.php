<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;

/** Hersteller, Marke oder Kategorie. */
class CatalogEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return array_filter([
            'id' => $this->id,
            'name' => $this->name,
            'is_global' => $this->isGlobal(),
            'editable' => ! $this->isGlobal(),
            'derived_from_id' => $this->derived_from_id,
            'content_language' => $this->contentLanguage()->value,
            'country' => $this->when(isset($this->country) || array_key_exists('country', $this->getAttributes()), $this->country ?? null),
            'website' => $this->when(array_key_exists('website', $this->getAttributes()), $this->website ?? null),
            'manufacturer_id' => $this->when(array_key_exists('manufacturer_id', $this->getAttributes()), $this->manufacturer_id ?? null),
            'parent_id' => $this->when(array_key_exists('parent_id', $this->getAttributes()), $this->parent_id ?? null),
        ], fn ($v) => ! $v instanceof MissingValue);
    }
}
