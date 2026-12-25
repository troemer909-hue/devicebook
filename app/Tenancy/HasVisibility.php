<?php

namespace App\Tenancy;

use App\Enums\Visibility;

/**
 * Für Modelle mit Spalte `visibility` ('internal' | 'customer_visible').
 * Neue Inhalte sind standardmäßig intern (sicherer Standard).
 */
trait HasVisibility
{
    public static function bootHasVisibility(): void
    {
        static::addGlobalScope(new VisibilityScope);

        static::creating(function ($model) {
            if ($model->getAttribute('visibility') === null) {
                $model->setAttribute('visibility', Visibility::Internal);
            }
        });
    }

    public function initializeHasVisibility(): void
    {
        $this->casts['visibility'] = Visibility::class;
    }

    public function isInternal(): bool
    {
        return $this->visibility === Visibility::Internal;
    }
}
