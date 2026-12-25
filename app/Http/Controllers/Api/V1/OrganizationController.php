<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrganizationResource;
use App\Models\Organization;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OrganizationController extends Controller
{
    /** Kundenorganisationen, auf die der Benutzer Zugriff hat (Mandant und Zuweisung über die Basisschicht). */
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Organization::class);

        return OrganizationResource::collection(Organization::query()->orderBy('name')->get());
    }
}
