<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Devices\CounterManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Devices\CounterReadingRequest;
use App\Http\Resources\CounterReadingResource;
use App\Models\CounterReading;
use App\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CounterReadingController extends Controller
{
    /** Verlauf, neueste zuerst; optional je Zähler. */
    public function index(Request $request, Device $device): AnonymousResourceCollection
    {
        $this->authorize('view', $device);
        $query = CounterReading::query()->where('device_id', $device->id)->orderByDesc('read_on')->orderByDesc('created_at');
        if ($request->filled('counter_key')) {
            $query->where('counter_key', $request->query('counter_key'));
        }

        return CounterReadingResource::collection($query->limit(500)->get());
    }

    /** Aktueller Stand je Zähler. */
    public function current(Device $device, CounterManager $counters): AnonymousResourceCollection
    {
        $this->authorize('view', $device);

        return CounterReadingResource::collection(collect($counters->current($device)));
    }

    public function store(CounterReadingRequest $request, Device $device, CounterManager $counters): JsonResponse
    {
        $this->authorize('update', $device);

        return (new CounterReadingResource($counters->record($request->user(), $device, $request->validated())))->response()->setStatusCode(201);
    }
}
