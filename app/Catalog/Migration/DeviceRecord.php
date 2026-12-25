<?php

namespace App\Catalog\Migration;

/** Ein Gerät aus Sicht der Migration: Kennung, aktuelle Typversion und Werte. */
final class DeviceRecord
{
    /** @param  array<string, mixed>  $values */
    public function __construct(public readonly string $id, public readonly string $typeVersionId, public readonly array $values) {}
}
