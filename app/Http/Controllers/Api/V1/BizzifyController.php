<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Integrations\BizzifyAcceptRequest;
use App\Http\Requests\Integrations\BizzifyContactsRequest;
use App\Http\Requests\Integrations\BizzifyEnabledRequest;
use App\Http\Requests\Integrations\BizzifyLinkRequest;
use App\Http\Requests\Integrations\BizzifySuggestionRequest;
use App\Http\Requests\Integrations\BizzifyUnlinkRequest;
use App\Integrations\Bizzify\BizzifyService;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Bizzify-Anbindung (DB-097/098), nur für den Eastcon-Mandanten; die Regeln stehen im BizzifyService. */
class BizzifyController extends Controller
{
    public function status(BizzifyService $bizzify): JsonResponse
    {
        return response()->json(['data' => $bizzify->status()]);
    }

    public function setEnabled(BizzifyEnabledRequest $request, BizzifyService $bizzify): JsonResponse
    {
        return response()->json(['data' => $bizzify->setEnabled($request->user(), (bool) $request->validated('enabled'))]);
    }

    public function contacts(BizzifyContactsRequest $request, BizzifyService $bizzify): JsonResponse
    {
        return response()->json(['data' => $bizzify->searchContacts($request->validated('query'))]);
    }

    public function matches(BizzifyUnlinkRequest $request, BizzifyService $bizzify): JsonResponse
    {
        $organization = Organization::query()->find($request->validated('organization_id')) ?? throw new HttpException(404);

        return response()->json(['data' => $bizzify->matches($organization), 'linked' => $bizzify->referenceFor($organization)]);
    }

    public function link(BizzifyLinkRequest $request, BizzifyService $bizzify): JsonResponse
    {
        $organization = Organization::query()->find($request->validated('organization_id')) ?? throw new HttpException(404);
        $ref = $bizzify->link($request->user(), $organization, $request->validated('external_id'));

        return response()->json(['data' => ['organization_id' => $organization->id, 'external_id' => $ref->external_id]]);
    }

    public function unlink(BizzifyUnlinkRequest $request, BizzifyService $bizzify): JsonResponse
    {
        $organization = Organization::query()->find($request->validated('organization_id')) ?? throw new HttpException(404);
        $bizzify->unlink($request->user(), $organization);

        return response()->json(['data' => ['organization_id' => $organization->id, 'external_id' => null]]);
    }

    public function suggestions(BizzifyService $bizzify): JsonResponse
    {
        return response()->json(['data' => $bizzify->suggestions()]);
    }

    public function pull(BizzifyService $bizzify): JsonResponse
    {
        return response()->json(['data' => ['new' => $bizzify->pull()]]);
    }

    public function accept(BizzifyAcceptRequest $request, BizzifyService $bizzify): JsonResponse
    {
        $data = $request->validated();
        $device = $bizzify->accept($request->user(), $data['suggestion_id'], array_filter(array_diff_key($data, ['suggestion_id' => 1]), fn ($v) => $v !== null));

        return response()->json(['data' => ['device_id' => $device->id]], 201);
    }

    public function dismiss(BizzifySuggestionRequest $request, BizzifyService $bizzify): JsonResponse
    {
        $bizzify->dismiss($request->validated('suggestion_id'));

        return response()->json(['data' => ['dismissed' => true]]);
    }

    public function outbox(BizzifyService $bizzify): JsonResponse
    {
        return response()->json(['data' => $bizzify->outbox()]);
    }

    public function retryOutbox(BizzifyService $bizzify): JsonResponse
    {
        return response()->json(['data' => $bizzify->flushOutbox(includeFailed: true)]);
    }
}
