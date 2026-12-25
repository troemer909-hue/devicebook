<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Raum oder Abteilung. */
class SiteChildResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'site_id' => $this->site_id, 'name' => $this->name, 'content_language' => $this->contentLanguage()->value];
    }
}
