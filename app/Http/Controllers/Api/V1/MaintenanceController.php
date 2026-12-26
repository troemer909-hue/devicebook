<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Maintenance\CalendarRequest;
use App\Http\Requests\Maintenance\MaintenanceCompleteRequest;
use App\Http\Requests\Maintenance\MaintenancePlanRequest;
use App\Http\Requests\Maintenance\MaintenanceTaskRequest;
use App\Http\Resources\MaintenancePlanResource;
use App\Http\Resources\MaintenanceTaskResource;
use App\Maintenance\CalendarQuery;
use App\Maintenance\MaintenanceManager;
use App\Models\Device;
use App\Models\MaintenancePlan;
use App\Models\MaintenanceTask;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MaintenanceController extends Controller
{
    public function plans(Device $device): AnonymousResourceCollection
    {
        $this->authorize('view', $device);

        return MaintenancePlanResource::collection(MaintenancePlan::query()->where('device_id', $device->id)->where('kind', 'maintenance')->with(['device', 'requirement'])->get());
    }

    public function storePlan(MaintenancePlanRequest $request, Device $device, MaintenanceManager $maintenance): JsonResponse
    {
        $this->authorize('update', $device);
        $this->authorize('create', MaintenancePlan::class);

        return (new MaintenancePlanResource($maintenance->createPlan($request->user(), $device, $request->validated())))->response()->setStatusCode(201);
    }

    public function updatePlan(MaintenancePlanRequest $request, MaintenancePlan $maintenancePlan, MaintenanceManager $maintenance): MaintenancePlanResource
    {
        $this->authorize('update', $maintenancePlan);

        return new MaintenancePlanResource($maintenance->updatePlan($maintenancePlan, $request->validated()));
    }

    /** Liste und Kalender: Filter nach Status, Gerät, Zuständigem und Zeitraum (Fälligkeit oder Termin). */
    public function tasks(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', MaintenanceTask::class);
        $q = MaintenanceTask::query()->where('kind', 'maintenance')->whereIn('device_id', Device::query()->visibleTo($request->user())->select('devices.id'))->orderByRaw('due_on IS NULL')->orderBy('due_on');
        foreach (['status', 'device_id', 'assignee_id'] as $f) {
            if ($request->filled($f)) {
                $q->where($f, $request->query($f));
            }
        }
        if ($request->filled('from')) {
            $q->whereRaw('COALESCE(planned_for, due_on) >= ?', [$request->query('from')]);
        }
        if ($request->filled('to')) {
            $q->whereRaw('COALESCE(planned_for, due_on) <= ?', [$request->query('to')]);
        }

        return MaintenanceTaskResource::collection($q->limit(500)->get());
    }

    public function calendar(CalendarRequest $request, CalendarQuery $calendar): JsonResponse
    {
        $this->authorize('viewAny', MaintenanceTask::class);

        return response()->json(['data' => $calendar->items($request->user(), $request->validated())]);
    }

    public function task(MaintenanceTask $maintenanceTask): MaintenanceTaskResource
    {
        $this->authorize('view', $maintenanceTask);

        return (new MaintenanceTaskResource($maintenanceTask))->withChecklist();
    }

    public function schedule(MaintenanceTaskRequest $request, MaintenanceTask $maintenanceTask, MaintenanceManager $maintenance): MaintenanceTaskResource
    {
        $this->authorize('update', $maintenanceTask);

        return new MaintenanceTaskResource($maintenance->schedule($maintenanceTask, $request->validated()));
    }

    public function complete(MaintenanceCompleteRequest $request, MaintenanceTask $maintenanceTask, MaintenanceManager $maintenance): MaintenanceTaskResource
    {
        $this->authorize('complete', $maintenanceTask);

        return new MaintenanceTaskResource($maintenance->complete($request->user(), $maintenanceTask, $request->validated()));
    }

    public function cancel(Request $request, MaintenanceTask $maintenanceTask, MaintenanceManager $maintenance): MaintenanceTaskResource
    {
        $this->authorize('update', $maintenanceTask);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);

        return new MaintenanceTaskResource($maintenance->cancel($request->user(), $maintenanceTask, $data['note'] ?? null));
    }
}
