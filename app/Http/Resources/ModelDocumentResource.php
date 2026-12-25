<?php

namespace App\Http\Resources;

use App\Models\ModelDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ModelDocument */
class ModelDocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'kind' => $this->kind, 'title' => $this->title, 'reference' => $this->reference, 'language' => $this->language, 'version_label' => $this->version_label];
    }
}
