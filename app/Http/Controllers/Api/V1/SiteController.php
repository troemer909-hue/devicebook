<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Sites\SiteManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sites\ResponsiblesRequest;
use App\Http\Requests\Sites\SiteRequest;
use App\Http\Resources\SiteResource;
use App\Models\Site;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class SiteController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Site::class);
        $sites = Site::query()->visibleTo($request->user())->with('responsibles')
            ->when($request->query('organization_id'), fn ($q, $id) => $q->where('organization_id', $id))->orderBy('name')->get();

        return SiteResource::collection($sites);
    }

    public function show(Site $site): SiteResource
    {
        $this->authorize('view', $site);

        return new SiteResource($site->load('responsibles'));
    }

    public function store(SiteRequest $request, SiteManager $sites): JsonResponse
    {
        $this->authorize('create', Site::class);

        return (new SiteResource($sites->create($request->validated())))->response()->setStatusCode(201);
    }

    public function update(SiteRequest $request, Site $site, SiteManager $sites): SiteResource
    {
        $this->authorize('update', $site);

        return new SiteResource($sites->update($site, $request->validated())->load('responsibles'));
    }

    public function destroy(Site $site, SiteManager $sites): Response
    {
        $this->authorize('delete', $site);
        $sites->delete($site);

        return response()->noContent();
    }

    public function setResponsibles(ResponsiblesRequest $request, Site $site, SiteManager $sites): SiteResource
    {
        $this->authorize('assign', $site);

        return new SiteResource($sites->setResponsibles($request->user(), $site, $request->validated('user_ids'))->load('responsibles'));
    }
}
