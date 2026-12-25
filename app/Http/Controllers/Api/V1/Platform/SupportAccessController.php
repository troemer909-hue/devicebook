<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Actions\Support\SupportAccessManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Support\EnterSupportAccessRequest;
use App\Http\Requests\Support\RequestSupportAccessRequest;
use App\Http\Resources\SupportAccessGrantResource;
use App\Http\Resources\UserResource;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Plattformseite des Support-Zugriffs (Recht platform.request_support). */
class SupportAccessController extends Controller
{
    public function index(Tenant $tenant, SupportAccessManager $support): AnonymousResourceCollection
    {
        $this->authorize('view', $tenant);

        return SupportAccessGrantResource::collection($support->listForTenant($tenant));
    }

    public function store(RequestSupportAccessRequest $request, Tenant $tenant, SupportAccessManager $support): JsonResponse
    {
        $this->authorize('view', $tenant);
        $v = $request->validated();
        $grant = $support->request($request->user(), $tenant, $v['reason'], $v['ticket'] ?? null, $v['duration_minutes']);

        return (new SupportAccessGrantResource($grant))->response()->setStatusCode(201);
    }

    /** Betritt eine freigegebene Anfrage; ab der nächsten Anfrage gilt der Lesezugriff auf den Mandanten. */
    public function enter(EnterSupportAccessRequest $request, SupportAccessManager $support): JsonResponse
    {
        $grant = $support->enter($request->user(), $request->validated('tenant_id'), $request->validated('grant_id'));

        return response()->json(['data' => ['grant_id' => $grant->id, 'until' => $grant->expires_at->toIso8601String()]]);
    }

    public function leave(Request $request, SupportAccessManager $support): JsonResponse
    {
        $support->leave($request->user());

        return response()->json(['data' => (new UserResource($request->user()->refresh()))->resolve()]);
    }
}
