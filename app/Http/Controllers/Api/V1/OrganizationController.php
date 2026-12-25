<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Organizations\CreateOrganization;
use App\Actions\Organizations\DeleteOrganization;
use App\Actions\Organizations\InviteCustomerAdmin;
use App\Enums\Locale;
use App\Enums\OrganizationScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\InviteCustomerAdminRequest;
use App\Http\Requests\Organizations\OrganizationRequest;
use App\Http\Resources\OrganizationResource;
use App\Http\Resources\UserResource;
use App\Models\Organization;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class OrganizationController extends Controller
{
    /** Kundenorganisationen, auf die der Benutzer Zugriff hat (Mandant und Zuweisung über die Basisschicht). */
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Organization::class);

        return OrganizationResource::collection(Organization::query()->orderBy('name')->get());
    }

    public function show(Organization $organization): OrganizationResource
    {
        $this->authorize('view', $organization);

        return new OrganizationResource($organization);
    }

    public function store(OrganizationRequest $request, CreateOrganization $create): JsonResponse
    {
        $this->authorize('create', Organization::class);

        return (new OrganizationResource($create->handle($request->validated())))->response()->setStatusCode(201);
    }

    public function update(OrganizationRequest $request, Organization $organization): OrganizationResource
    {
        $this->authorize('update', $organization);
        $organization->update($request->validated());

        return new OrganizationResource($organization->refresh());
    }

    public function destroy(Organization $organization, DeleteOrganization $delete): Response
    {
        $this->authorize('delete', $organization);
        $delete->handle($organization);

        return response()->noContent();
    }

    /** Kundenadministrator des Kunden einladen. */
    public function inviteAdmin(InviteCustomerAdminRequest $request, Organization $organization, InviteCustomerAdmin $invite): JsonResponse
    {
        // Sichtbarkeit des Kunden genügt (Kundenadministratoren sehen nur ihren Kunden); das Recht users.manage prüft die Route.
        $this->authorize('view', $organization);
        $this->authorize('create', User::class);
        $v = $request->validated();
        $user = $invite->handle($request->user(), $organization, $v['name'], $v['email'], isset($v['locale']) ? Locale::from($v['locale']) : null);

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    /** Benutzer, die für den Kunden zuständig sind (zugewiesen oder mit Zugriff auf alle Kunden). */
    public function responsibles(Request $request, Organization $organization): JsonResponse
    {
        $this->authorize('view', $organization);
        $this->authorize('viewAny', User::class);
        $assigned = UserOrganization::query()->where('organization_id', $organization->id)->pluck('user_id');
        $users = User::query()
            ->where(fn ($q) => $q->whereIn('id', $assigned)->orWhere('organization_scope', OrganizationScope::All->value))
            ->orderBy('name')->get()
            ->filter(fn (User $u) => $request->user()->can('view', $u));

        return response()->json(['data' => $users->values()->map(fn (User $u) => [
            'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'status' => $u->status->value,
            'scope' => $u->organization_scope->value, 'roles' => $u->roles()->pluck('key')->all(),
        ])]);
    }
}
