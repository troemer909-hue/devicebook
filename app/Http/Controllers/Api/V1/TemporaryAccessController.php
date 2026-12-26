<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Users\TemporaryAccessManager;
use App\Enums\Locale;
use App\Http\Controllers\Controller;
use App\Http\Requests\Users\TemporaryAccessRequest;
use App\Http\Requests\Users\TemporaryAccessRevokeRequest;
use App\Models\Organization;
use App\Models\TemporaryAccess;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

/** Zeitlich begrenzte Zugänge externer Prüfer (DB-099); die Regeln stehen im TemporaryAccessManager. */
class TemporaryAccessController extends Controller
{
    public function index(): JsonResponse
    {
        $this->authorize('viewAny', TemporaryAccess::class);
        $rows = TemporaryAccess::query()->orderByDesc('created_at')->orderByDesc('id')->limit(200)->get();
        $users = User::query()->whereIn('id', $rows->pluck('user_id'))->get()->keyBy('id');

        return response()->json(['data' => $rows->map(fn ($a) => $this->item($a, $users[$a->user_id] ?? null))->values()]);
    }

    public function store(TemporaryAccessRequest $request, TemporaryAccessManager $manager): JsonResponse
    {
        $this->authorize('create', TemporaryAccess::class);
        $v = $request->validated();
        $organization = Organization::query()->find($v['organization_id']) ?? abort(404);
        $this->authorize('view', $organization);
        $access = $manager->invite($request->user(), $organization, $v['name'], $v['email'], isset($v['locale']) ? Locale::from($v['locale']) : Locale::De, Carbon::parse($v['expires_at']), $v['purpose'] ?? null);

        return response()->json(['data' => $this->item($access, User::query()->find($access->user_id))], 201);
    }

    public function revoke(TemporaryAccessRevokeRequest $request, TemporaryAccess $access, TemporaryAccessManager $manager): JsonResponse
    {
        $this->authorize('update', $access);

        return response()->json(['data' => $this->item($manager->revoke($request->user(), $access, $request->validated('reason')), User::query()->find($access->user_id))]);
    }

    /** @return array<string, mixed> */
    private function item(TemporaryAccess $a, ?User $user): array
    {
        return ['id' => $a->id, 'organization_id' => $a->organization_id, 'name' => $user?->name, 'email' => $user?->email, 'purpose' => $a->purpose, 'state' => $a->state(), 'expires_at' => $a->expires_at->toIso8601String(), 'revoked_at' => $a->revoked_at?->toIso8601String()];
    }
}
