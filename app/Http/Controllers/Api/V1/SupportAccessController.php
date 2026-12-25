<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Support\SupportAccessManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Support\ApproveSupportAccessRequest;
use App\Http\Resources\SupportAccessGrantResource;
use App\Models\SupportAccessGrant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Mandantenseite des Support-Zugriffs: Anfragen sehen, freigeben, ablehnen, widerrufen. */
class SupportAccessController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', SupportAccessGrant::class);

        return SupportAccessGrantResource::collection(SupportAccessGrant::query()->latest('requested_at')->limit(100)->get());
    }

    public function approve(ApproveSupportAccessRequest $request, SupportAccessGrant $grant, SupportAccessManager $support): SupportAccessGrantResource
    {
        $this->authorize('update', $grant);

        return new SupportAccessGrantResource($support->approve($request->user(), $grant, $request->validated('duration_minutes')));
    }

    public function deny(Request $request, SupportAccessGrant $grant, SupportAccessManager $support): SupportAccessGrantResource
    {
        $this->authorize('update', $grant);

        return new SupportAccessGrantResource($support->deny($request->user(), $grant));
    }

    public function revoke(Request $request, SupportAccessGrant $grant, SupportAccessManager $support): SupportAccessGrantResource
    {
        $this->authorize('update', $grant);

        return new SupportAccessGrantResource($support->revoke($request->user(), $grant));
    }
}
