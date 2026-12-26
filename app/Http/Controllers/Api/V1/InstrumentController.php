<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instruments\CalibrationRequest;
use App\Http\Requests\Instruments\InstrumentRequest;
use App\Http\Resources\CalibrationResource;
use App\Http\Resources\InstrumentResource;
use App\Instruments\InstrumentManager;
use App\Models\MeasuringInstrument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InstrumentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', MeasuringInstrument::class);
        $q = MeasuringInstrument::query()->orderBy('name');
        if (! $request->boolean('with_retired')) {
            $q->whereNull('retired_on');
        }

        return InstrumentResource::collection($q->limit(500)->get());
    }

    public function store(InstrumentRequest $request, InstrumentManager $instruments): JsonResponse
    {
        $this->authorize('create', MeasuringInstrument::class);

        return (new InstrumentResource($instruments->create($request->user(), $request->validated())))->response()->setStatusCode(201);
    }

    public function show(MeasuringInstrument $instrument): InstrumentResource
    {
        $this->authorize('view', $instrument);

        return new InstrumentResource($instrument);
    }

    public function update(InstrumentRequest $request, MeasuringInstrument $instrument, InstrumentManager $instruments): InstrumentResource
    {
        $this->authorize('update', $instrument);

        return new InstrumentResource($instruments->update($instrument, $request->validated()));
    }

    public function retire(Request $request, MeasuringInstrument $instrument, InstrumentManager $instruments): InstrumentResource
    {
        $this->authorize('update', $instrument);
        $data = $request->validate(['retired_on' => ['nullable', 'date_format:Y-m-d']]);

        return new InstrumentResource($instruments->retire($instrument, $data['retired_on'] ?? now()->toDateString()));
    }

    public function calibrations(MeasuringInstrument $instrument): AnonymousResourceCollection
    {
        $this->authorize('view', $instrument);

        return CalibrationResource::collection($instrument->calibrations()->limit(200)->get());
    }

    public function calibrate(CalibrationRequest $request, MeasuringInstrument $instrument, InstrumentManager $instruments): JsonResponse
    {
        $this->authorize('update', $instrument);

        return (new CalibrationResource($instruments->calibrate($request->user(), $instrument, $request->validated())))->response()->setStatusCode(201);
    }
}
