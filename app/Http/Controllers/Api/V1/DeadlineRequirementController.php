<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\CatalogManager;
use App\Actions\Catalog\DeadlineRuleManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\DeadlineRequirementRequest;
use App\Http\Resources\DeadlineRequirementResource;
use App\Http\Resources\DeadlineRuleVersionResource;
use App\Models\DeadlineRequirement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class DeadlineRequirementController extends Controller
{
    public function index(Request $request, CatalogManager $catalog): AnonymousResourceCollection
    {
        $this->authorize('viewAny', DeadlineRequirement::class);
        $query = $catalog->visible(DeadlineRequirement::class)->with('versions')->orderBy('name');
        foreach (['device_type_id', 'device_model_id', 'kind'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->query($filter));
            }
        }

        return DeadlineRequirementResource::collection($query->get());
    }

    public function show(DeadlineRequirement $requirement): DeadlineRequirementResource
    {
        $this->authorize('view', $requirement);

        return new DeadlineRequirementResource($requirement->load('versions'));
    }

    public function store(DeadlineRequirementRequest $request, DeadlineRuleManager $rules): JsonResponse
    {
        $this->authorize('create', DeadlineRequirement::class);

        return (new DeadlineRequirementResource($rules->create($request->validated())->load('versions')))->response()->setStatusCode(201);
    }

    public function update(DeadlineRequirementRequest $request, DeadlineRequirement $requirement, DeadlineRuleManager $rules): DeadlineRequirementResource
    {
        $this->authorize('update', $requirement);

        return new DeadlineRequirementResource($rules->update($requirement, $request->validated())->load('versions'));
    }

    public function destroy(DeadlineRequirement $requirement, DeadlineRuleManager $rules): Response
    {
        $this->authorize('delete', $requirement);
        $rules->delete($requirement);

        return response()->noContent();
    }

    public function copy(DeadlineRequirement $requirement, DeadlineRuleManager $rules): JsonResponse
    {
        $this->authorize('copy', $requirement);

        return (new DeadlineRequirementResource($rules->copy($requirement)->load('versions')))->response()->setStatusCode(201);
    }

    public function deriveVersion(DeadlineRequirement $requirement, DeadlineRuleManager $rules): JsonResponse
    {
        $this->authorize('derive', $requirement);

        return (new DeadlineRuleVersionResource($rules->deriveVersion($requirement)))->response()->setStatusCode(201);
    }
}
