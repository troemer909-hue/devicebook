<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Devices\LabelBatchRequest;
use App\Http\Requests\Devices\LabelSettingsRequest;
use App\Http\Resources\LabelBatchResource;
use App\Labels\LabelManager;
use App\Models\Device;
use App\Models\LabelBatch;
use App\Models\TenantSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LabelController extends Controller
{
    public function settings(LabelManager $labels): JsonResponse
    {
        return response()->json(['data' => $labels->settings(), 'layouts' => array_keys((array) config('labels.layouts'))]);
    }

    public function saveSettings(LabelSettingsRequest $request, LabelManager $labels): JsonResponse
    {
        $this->authorize('update', new TenantSetting(['tenant_id' => $request->user()->effectiveTenantId()]));

        return response()->json(['data' => $labels->saveSettings($request->validated())]);
    }

    public function store(LabelBatchRequest $request, LabelManager $labels): JsonResponse
    {
        $this->authorize('create', LabelBatch::class);

        return $this->accepted($labels->start($request->user(), (array) $request->validated('device_ids'), $request->validated()));
    }

    public function storeForDevice(LabelBatchRequest $request, Device $device, LabelManager $labels): JsonResponse
    {
        $this->authorize('update', $device);

        return $this->accepted($labels->start($request->user(), [$device->id], $request->validated()));
    }

    public function show(LabelBatch $batch): LabelBatchResource
    {
        $this->authorize('view', $batch);

        return new LabelBatchResource($batch);
    }

    public function download(Request $request, LabelBatch $batch, LabelManager $labels): StreamedResponse
    {
        $this->authorize('view', $batch);
        $path = $labels->download($request->user(), $batch);

        return Storage::disk('local')->download($path, 'qr-etiketten-'.substr($batch->id, 0, 8).'.pdf', ['Content-Type' => 'application/pdf', 'Cache-Control' => 'no-store, private']);
    }

    private function accepted(LabelBatch $batch): JsonResponse
    {
        return (new LabelBatchResource($batch))->response()->setStatusCode(202);
    }
}
