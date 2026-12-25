<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Organizations\AssignResponsibilities;
use App\Enums\OrganizationScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\ResponsibilityRequest;
use App\Http\Resources\UserResource;
use App\Models\User;

class ResponsibilityController extends Controller
{
    /** Zuständigkeit (alle Kunden oder Auswahl) eines Benutzers festlegen. */
    public function update(ResponsibilityRequest $request, User $user, AssignResponsibilities $assign): UserResource
    {
        $this->authorize('update', $user);
        $v = $request->validated();

        return new UserResource($assign->handle($request->user(), $user, OrganizationScope::from($v['scope']), $v['organization_ids']));
    }
}
