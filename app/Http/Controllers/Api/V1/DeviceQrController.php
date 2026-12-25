<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Devices\QrTokenManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Devices\QrResolveRequest;
use App\Http\Requests\Devices\ReasonRequest;
use App\Http\Resources\QrTokenResource;
use App\Models\Device;
use App\Models\DeviceQrToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DeviceQrController extends Controller
{
    public function index(Device $device): AnonymousResourceCollection
    {
        $this->authorize('view', $device);

        return QrTokenResource::collection(DeviceQrToken::query()->where('device_id', $device->id)->orderBy('issued_at')->orderByRaw("status = 'active'")->get());
    }

    public function store(Device $device, QrTokenManager $qr): JsonResponse
    {
        $this->authorize('update', $device);
        [$token, $plain] = $qr->issue(request()->user(), $device);

        return $this->issued($token, $plain);
    }

    public function reissue(ReasonRequest $request, Device $device, QrTokenManager $qr): JsonResponse
    {
        $this->authorize('update', $device);
        [$token, $plain] = $qr->reissue($request->user(), $device, $request->validated('reason'));

        return $this->issued($token, $plain);
    }

    public function deactivate(ReasonRequest $request, DeviceQrToken $qrToken, QrTokenManager $qr): QrTokenResource
    {
        $this->authorize('update', $qrToken->device);

        return new QrTokenResource($qr->deactivate($request->user(), $qrToken, $request->validated('reason')));
    }

    /** Auflösung nach Anmeldung: Gerätekennung oder eine neutrale Antwort, die nichts über den Grund verrät. */
    public function resolve(QrResolveRequest $request, QrTokenManager $qr): JsonResponse
    {
        $device = $qr->resolve($request->user(), (string) $request->input('token'));
        if ($device === null) {
            return response()->json(['message' => __('devices.qr_neutral')], 404);
        }

        return response()->json(['data' => ['device_id' => $device->id]]);
    }

    private function issued(DeviceQrToken $token, string $plain): JsonResponse
    {
        return (new QrTokenResource($token, ['token' => $plain, 'url' => url('/q/'.$plain)]))->response()->setStatusCode(201);
    }
}
