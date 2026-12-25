<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Sites\SiteManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sites\NameRequest;
use App\Http\Resources\SiteChildResource;
use App\Models\Department;
use App\Models\Site;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class DepartmentController extends Controller
{
    public function index(Site $site): AnonymousResourceCollection
    {
        $this->authorize('view', $site);

        return SiteChildResource::collection($site->departments()->orderBy('name')->get());
    }

    public function store(NameRequest $request, Site $site, SiteManager $sites): JsonResponse
    {
        $this->authorize('update', $site);

        return (new SiteChildResource($sites->addChild($site, Department::class, $request->validated())))->response()->setStatusCode(201);
    }

    public function update(NameRequest $request, Department $department): SiteChildResource
    {
        $this->authorize('update', $department);
        $department->update($request->validated());

        return new SiteChildResource($department);
    }

    public function destroy(Department $department): Response
    {
        $this->authorize('delete', $department);
        $department->delete();

        return response()->noContent();
    }
}
