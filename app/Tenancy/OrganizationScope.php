<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class OrganizationScope implements Scope
{
    /** @param  string  $column  Spalte mit der Organisation (bei Organization selbst: 'id') */
    public function __construct(private readonly string $column = 'organization_id') {}

    public function apply(Builder $builder, Model $model): void
    {
        $ctx = app(TenantContext::class);
        if ($ctx->isSystem() || $ctx->organizationIds() === null) {
            return;
        }
        $builder->whereIn($model->qualifyColumn($this->column), $ctx->organizationIds());
    }
}
