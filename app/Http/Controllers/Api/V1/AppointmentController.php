<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Service\AppointmentCancelRequest;
use App\Http\Requests\Service\AppointmentRequest;
use App\Http\Resources\AppointmentResource;
use App\Models\Appointment;
use App\Models\Device;
use App\Models\ServiceRequest;
use App\Service\AppointmentManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Termine im Service (DB-084); die Regeln stehen im AppointmentManager. */
class AppointmentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Appointment::class);
        $q = Appointment::query()->whereIn('device_id', Device::query()->visibleTo($request->user())->select('devices.id'))->orderBy('starts_at')->orderBy('id');
        if ($request->filled('from')) {
            $q->where('ends_at', '>=', $request->query('from'));
        }
        if ($request->filled('to')) {
            $q->where('starts_at', '<=', $request->query('to'));
        }
        if ($request->filled('technician_id')) {
            $q->where('technician_id', $request->query('technician_id'));
        }
        if ($request->filled('status')) {
            $q->whereIn('status', (array) $request->query('status'));
        } else {
            $q->where('status', '!=', 'cancelled');
        }

        return AppointmentResource::collection($q->limit(500)->get());
    }

    public function store(AppointmentRequest $request, ServiceRequest $serviceRequest, AppointmentManager $appointments): JsonResponse
    {
        $this->authorize('work', $serviceRequest);
        [$appointment] = $appointments->propose($request->user(), $serviceRequest, $request->validated());

        return (new AppointmentResource($appointment))->response()->setStatusCode(201);
    }

    public function update(AppointmentRequest $request, Appointment $appointment, AppointmentManager $appointments): AppointmentResource
    {
        $this->authorize('update', $appointment);
        [$appointment] = $appointments->reschedule($request->user(), $appointment, $request->validated());

        return new AppointmentResource($appointment);
    }

    public function confirm(Request $request, Appointment $appointment, AppointmentManager $appointments): AppointmentResource
    {
        $this->authorize('confirm', $appointment);

        return new AppointmentResource($appointments->confirm($request->user(), $appointment));
    }

    public function cancel(AppointmentCancelRequest $request, Appointment $appointment, AppointmentManager $appointments): AppointmentResource
    {
        $this->authorize('cancel', $appointment);

        return new AppointmentResource($appointments->cancel($request->user(), $appointment, $request->validated('reason')));
    }
}
