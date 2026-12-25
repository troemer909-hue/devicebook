<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Devices\ComponentManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Devices\ComponentRequest;
use App\Http\Requests\Devices\ReasonRequest;
use App\Http\Resources\ComponentLinkResource;
use App\Models\Device;
use App\Models\DeviceComponentLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DeviceComponentController extends Controller
{
    public function index(Device $device): AnonymousResourceCollection
    {
        $this->authorize('view', $device);

        return ComponentLinkResource::collection($device->components()->with('child')->get());
    }

    public function store(ComponentRequest $request, Device $device, ComponentManager $components): JsonResponse
    {
        $this->authorize('update', $device);
        $link = $components->attach($request->user(), $device, $request->validated('child_device_id'), $request->validated('label'));

        return (new ComponentLinkResource($link->load('child')))->response()->setStatusCode(201);
    }

    public function detach(ReasonRequest $request, DeviceComponentLink $link, ComponentManager $components): ComponentLinkResource
    {
        $this->authorize('update', $link->parent);

        return new ComponentLinkResource($components->detach($request->user(), $link, $request->validated('reason'))->load('child'));
    }

    public function swap(ComponentRequest $request, DeviceComponentLink $link, ComponentManager $components): ComponentLinkResource
    {
        $this->authorize('update', $link->parent);

        return new ComponentLinkResource($components->swap($request->user(), $link, $request->validated('child_device_id'), (string) $request->validated('reason'))->load('child'));
    }
}
