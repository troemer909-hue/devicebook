<?php

namespace App\Tenancy;

use App\Enums\Visibility;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Blendet interne Inhalte für Benutzer ohne Berechtigung content.view_internal aus.
 * Fail-closed: ohne angemeldeten Benutzer (außerhalb des Systemkontexts) nur "für Kunde sichtbar".
 */
class VisibilityScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (app(TenantContext::class)->isSystem()) {
            return;
        }
        $user = Auth::user();
        if ($user instanceof Authenticatable && method_exists($user, 'hasPermission') && $user->hasPermission('content.view_internal')) {
            return;
        }
        $builder->where($model->qualifyColumn('visibility'), Visibility::CustomerVisible->value);
    }
}
