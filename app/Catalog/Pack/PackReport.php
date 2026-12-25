<?php

namespace App\Catalog\Pack;

/** Ergebnis eines Paketimports. */
final class PackReport
{
    /** @var array<string, int> */
    public array $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'locked' => 0];

    /** @var list<string> */
    public array $errors = [];

    /** @var list<string> */
    public array $warnings = [];

    public function ok(): bool
    {
        return $this->errors === [];
    }
}
