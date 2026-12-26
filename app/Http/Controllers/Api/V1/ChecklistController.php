<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\ChecklistManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Checklists\ChecklistItemsRequest;
use App\Http\Requests\Checklists\ChecklistRequest;
use App\Http\Resources\ChecklistResource;
use App\Http\Resources\ChecklistVersionResource;
use App\Models\Checklist;
use App\Models\ChecklistVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ChecklistController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Checklist::class);
        $query = Checklist::query()->with('versions')->orderBy('name');
        foreach (['device_type_id', 'device_model_id', 'kind'] as $f) {
            if ($request->filled($f)) {
                $query->where($f, $request->query($f));
            }
        }

        return ChecklistResource::collection($query->limit(200)->get());
    }

    public function store(ChecklistRequest $request, ChecklistManager $lists): JsonResponse
    {
        $this->authorize('create', Checklist::class);

        return (new ChecklistResource($lists->create($request->validated())->load('versions')))->response()->setStatusCode(201);
    }

    public function show(Checklist $checklist): ChecklistResource
    {
        $this->authorize('view', $checklist);

        return new ChecklistResource($checklist->load('versions'));
    }

    public function update(ChecklistRequest $request, Checklist $checklist, ChecklistManager $lists): ChecklistResource
    {
        $this->authorize('update', $checklist);

        return new ChecklistResource($lists->update($checklist, $request->validated())->load('versions'));
    }

    public function destroy(Checklist $checklist, ChecklistManager $lists): Response
    {
        $this->authorize('delete', $checklist);
        $lists->delete($checklist);

        return response()->noContent();
    }

    public function derive(Checklist $checklist, ChecklistManager $lists): JsonResponse
    {
        $this->authorize('derive', $checklist);

        return (new ChecklistVersionResource($lists->deriveVersion($checklist)->load('items')))->response()->setStatusCode(201);
    }

    public function version(ChecklistVersion $checklistVersion): ChecklistVersionResource
    {
        $this->authorize('view', $checklistVersion);

        return new ChecklistVersionResource($checklistVersion->load('items'));
    }

    public function setItems(ChecklistItemsRequest $request, ChecklistVersion $checklistVersion, ChecklistManager $lists): ChecklistVersionResource
    {
        $this->authorize('update', $checklistVersion);

        return new ChecklistVersionResource($lists->setItems($checklistVersion, $request->validated('items')));
    }

    public function updateVersion(Request $request, ChecklistVersion $checklistVersion, ChecklistManager $lists): ChecklistVersionResource
    {
        $this->authorize('update', $checklistVersion);
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:2000']]);

        return new ChecklistVersionResource($lists->updateVersion($checklistVersion, $data)->load('items'));
    }

    public function destroyVersion(ChecklistVersion $checklistVersion, ChecklistManager $lists): Response
    {
        $this->authorize('delete', $checklistVersion);
        $lists->deleteVersion($checklistVersion);

        return response()->noContent();
    }

    public function approve(Request $request, ChecklistVersion $checklistVersion, ChecklistManager $lists): ChecklistVersionResource
    {
        $this->authorize('approve', $checklistVersion);

        return new ChecklistVersionResource($lists->approve($checklistVersion, $request->user()));
    }

    public function withdraw(ChecklistVersion $checklistVersion, ChecklistManager $lists): ChecklistVersionResource
    {
        $this->authorize('approve', $checklistVersion);

        return new ChecklistVersionResource($lists->withdraw($checklistVersion)->load('items'));
    }
}
