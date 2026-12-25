<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Users\ChangeUserRole;
use App\Actions\Users\ChangeUserStatus;
use App\Actions\Users\CreateUser;
use App\Enums\Locale;
use App\Enums\OrganizationScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Users\ChangeRoleRequest;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Resources\UserSummaryResource;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    /** Benutzer, die der Abfragende verwalten bzw. sehen darf (Mandant, Kundenzuordnung und Policy). */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', User::class);
        $users = User::query()->with('roles')->orderBy('name')->get()->filter(fn (User $u) => $request->user()->can('view', $u));

        return UserSummaryResource::collection($users->values());
    }

    public function store(StoreUserRequest $request, CreateUser $create): JsonResponse
    {
        $this->authorize('create', User::class);
        $v = $request->validated();
        $user = $create->handle(
            $request->user(), $v['name'], $v['email'], Locale::tryFrom($v['locale'] ?? '') ?? Locale::De, $v['role'],
            OrganizationScope::from($v['scope']), $v['organization_ids'],
        );

        return (new UserSummaryResource($user->load('roles')))->response()->setStatusCode(201);
    }

    public function changeRole(ChangeRoleRequest $request, User $user, ChangeUserRole $change): UserSummaryResource
    {
        $this->authorize('update', $user);

        return new UserSummaryResource($change->handle($request->user(), $user, $request->validated('role'))->load('roles'));
    }

    public function disable(Request $request, User $user, ChangeUserStatus $status): UserSummaryResource
    {
        $this->authorize('update', $user);

        return new UserSummaryResource($status->disable($request->user(), $user)->load('roles'));
    }

    public function enable(Request $request, User $user, ChangeUserStatus $status): UserSummaryResource
    {
        $this->authorize('update', $user);

        return new UserSummaryResource($status->enable($request->user(), $user)->load('roles'));
    }

    /** Rollen, die der Abfragende vergeben darf: nur solche, deren Rechte er selbst besitzt (Schutz vor Rechteausweitung). */
    public function assignableRoles(Request $request): JsonResponse
    {
        $this->authorize('viewAny', User::class);
        $own = $request->user()->permissionKeys();
        $roles = Role::query()->get()
            ->filter(fn (Role $r) => ! ($r->systemRole()?->isPlatform() ?? false))
            ->map(fn (Role $r) => [
                'id' => $r->id, 'key' => $r->key, 'name' => $r->is_system ? __('roles.'.$r->key) : $r->name,
                'assignable' => array_diff($r->permissionKeys(), $own) === [],
            ])->sortBy('name')->values();

        return response()->json(['data' => $roles]);
    }
}
