<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Service\ServiceAssignRequest;
use App\Http\Requests\Service\ServiceAttachmentReportRequest;
use App\Http\Requests\Service\ServiceAttachmentRequest;
use App\Http\Requests\Service\ServiceLinkTaskRequest;
use App\Http\Requests\Service\ServiceReopenRequest;
use App\Http\Requests\Service\ServiceReplyRequest;
use App\Http\Requests\Service\ServiceRequestCreateRequest;
use App\Http\Requests\Service\ServiceTransitionRequest;
use App\Http\Requests\Service\WorkOrderRequest;
use App\Http\Resources\ServiceRequestResource;
use App\Models\Device;
use App\Models\ServiceAttachment;
use App\Models\ServiceRequest;
use App\Service\ServiceAttachmentManager;
use App\Service\ServiceRequestManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Service Desk (DB-080): dünner Controller, die Regeln stehen im ServiceRequestManager und im Statusautomaten. */
class ServiceRequestController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', ServiceRequest::class);
        $q = ServiceRequest::query()->with('device:id,name')->whereIn('device_id', Device::query()->visibleTo($request->user())->select('devices.id'));
        foreach (['status', 'priority', 'device_id', 'assignee_id'] as $f) {
            if ($request->filled($f)) {
                $q->whereIn($f, (array) $request->query($f));
            }
        }
        if ($request->boolean('mine')) {
            $q->where('assignee_id', $request->user()->id);
        }
        if ($request->boolean('open')) {
            $q->whereNotIn('status', ['completed', 'cancelled']);
        }

        return ServiceRequestResource::collection($q->orderByDesc('number')->paginate(min(max((int) $request->query('per_page', 25), 1), 100)));
    }

    public function show(ServiceRequest $serviceRequest): ServiceRequestResource
    {
        $this->authorize('view', $serviceRequest);

        return (new ServiceRequestResource($serviceRequest->load(['device:id,name', 'messages', 'statusChanges', 'workOrders'])))->withDetail();
    }

    public function store(ServiceRequestCreateRequest $request, ServiceRequestManager $service): JsonResponse
    {
        $this->authorize('create', ServiceRequest::class);

        return (new ServiceRequestResource($service->create($request->user(), $request->validated())->load('device:id,name')))->response()->setStatusCode(201);
    }

    public function transition(ServiceTransitionRequest $request, ServiceRequest $serviceRequest, ServiceRequestManager $service): ServiceRequestResource
    {
        $this->authorize('transition', $serviceRequest);

        return new ServiceRequestResource($service->transition($request->user(), $serviceRequest, $request->validated('status'), $request->validated('reason'))->load('device:id,name'));
    }

    public function assign(ServiceAssignRequest $request, ServiceRequest $serviceRequest, ServiceRequestManager $service): ServiceRequestResource
    {
        $this->authorize('assign', $serviceRequest);

        return new ServiceRequestResource($service->assign($request->user(), $serviceRequest, $request->validated('assignee_id'))->load('device:id,name'));
    }

    public function reply(ServiceReplyRequest $request, ServiceRequest $serviceRequest, ServiceRequestManager $service): JsonResponse
    {
        $this->authorize('reply', $serviceRequest);
        $message = $service->reply($request->user(), $serviceRequest, $request->validated('body'), $request->validated('visibility') ?? 'customer');

        return response()->json(['data' => ['id' => $message->id, 'visibility' => $message->visibility, 'body' => $message->body, 'author_name' => $message->author_name, 'status' => $serviceRequest->refresh()->status]], 201);
    }

    public function reopen(ServiceReopenRequest $request, ServiceRequest $serviceRequest, ServiceRequestManager $service): JsonResponse
    {
        $this->authorize('reopen', $serviceRequest);

        return (new ServiceRequestResource($service->reopen($request->user(), $serviceRequest, $request->validated('reason'))->load('device:id,name')))->response()->setStatusCode(201);
    }

    public function attach(ServiceAttachmentRequest $request, ServiceRequest $serviceRequest, ServiceAttachmentManager $attachments): JsonResponse
    {
        $this->authorize('reply', $serviceRequest);
        $attachment = $attachments->add($request->user(), $serviceRequest, $request->file('file'), $request->validated('message_id'), $request->validated('visibility') ?? 'customer');

        return response()->json(['data' => ['id' => $attachment->id, 'document_id' => $attachment->document_id]], 201);
    }

    public function reportAttachment(ServiceAttachmentReportRequest $request, ServiceAttachment $serviceAttachment, ServiceAttachmentManager $attachments): JsonResponse
    {
        $this->authorize('report', $serviceAttachment);
        $a = $attachments->report($request->user(), $serviceAttachment, $request->validated('reason'));

        return response()->json(['data' => ['id' => $a->id, 'reported' => $a->reported]]);
    }

    public function linkTask(ServiceLinkTaskRequest $request, ServiceRequest $serviceRequest, ServiceRequestManager $service): JsonResponse
    {
        $this->authorize('work', $serviceRequest);
        $task = $service->linkTask($request->user(), $serviceRequest, $request->validated('task_id'));

        return response()->json(['data' => ['id' => $task->id, 'kind' => $task->kind, 'title' => $task->title]], 201);
    }

    public function documentWork(WorkOrderRequest $request, ServiceRequest $serviceRequest, ServiceRequestManager $service): JsonResponse
    {
        $this->authorize('work', $serviceRequest);
        $order = $service->documentWork($request->user(), $serviceRequest, $request->validated());

        return response()->json(['data' => ['id' => $order->id, 'performed_on' => $order->performed_on->toDateString(), 'work_done' => $order->work_done, 'duration_minutes' => $order->duration_minutes]], 201);
    }
}
