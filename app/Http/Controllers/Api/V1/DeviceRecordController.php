<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Devices\RecordManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Records\InstallationRequest;
use App\Http\Requests\Records\TrainingRequest;
use App\Http\Resources\RecordResource;
use App\Models\Device;
use App\Models\Installation;
use App\Models\Training;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Register der Geräteakte: Installationen und Einweisungen. */
class DeviceRecordController extends Controller
{
    public function installations(Device $device): AnonymousResourceCollection
    {
        $this->authorize('view', $device);

        return RecordResource::collection(Installation::query()->where('device_id', $device->id)->orderByDesc('installed_on')->get());
    }

    public function storeInstallation(InstallationRequest $request, Device $device, RecordManager $records): JsonResponse
    {
        $this->authorize('update', $device);

        return (new RecordResource($records->installation($request->user(), $device, $request->validated())))->response()->setStatusCode(201);
    }

    public function updateInstallation(InstallationRequest $request, Installation $installation, RecordManager $records): RecordResource
    {
        $this->authorize('update', $installation);

        return new RecordResource($records->updateInstallation($installation, $request->validated()));
    }

    public function trainings(Device $device): AnonymousResourceCollection
    {
        $this->authorize('view', $device);

        return RecordResource::collection(Training::query()->where('device_id', $device->id)->with('participants')->orderByDesc('trained_on')->get());
    }

    public function storeTraining(TrainingRequest $request, Device $device, RecordManager $records): JsonResponse
    {
        $this->authorize('update', $device);

        return (new RecordResource($records->training($request->user(), $device, $request->validated())))->response()->setStatusCode(201);
    }

    public function updateTraining(TrainingRequest $request, Training $training, RecordManager $records): RecordResource
    {
        $this->authorize('update', $training);

        return new RecordResource($records->updateTraining($request->user(), $training, $request->validated()));
    }

    public function anonymizeTraining(Training $training, RecordManager $records): RecordResource
    {
        $this->authorize('release', $training);

        return new RecordResource($records->anonymize(request()->user(), $training));
    }
}
