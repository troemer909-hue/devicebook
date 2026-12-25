<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Sites\SiteManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sites\NameRequest;
use App\Http\Resources\SiteChildResource;
use App\Models\Site;
use App\Models\SiteRoom;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class SiteRoomController extends Controller
{
    public function index(Site $site): AnonymousResourceCollection
    {
        $this->authorize('view', $site);

        return SiteChildResource::collection($site->rooms()->orderBy('name')->get());
    }

    public function store(NameRequest $request, Site $site, SiteManager $sites): JsonResponse
    {
        $this->authorize('update', $site);

        return (new SiteChildResource($sites->addChild($site, SiteRoom::class, $request->validated())))->response()->setStatusCode(201);
    }

    public function update(NameRequest $request, SiteRoom $room): SiteChildResource
    {
        $this->authorize('update', $room);
        $room->update($request->validated());

        return new SiteChildResource($room);
    }

    public function destroy(SiteRoom $room): Response
    {
        $this->authorize('delete', $room);
        $room->delete();

        return response()->noContent();
    }
}
