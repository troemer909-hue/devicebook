<?php

namespace App\Retention;

use App\Models\TenantSetting;
use Illuminate\Validation\ValidationException;

/** Wirksame Aufbewahrungsfristen eines Mandanten: Voreinstellung aus config/retention.php, überschrieben durch die Mandanteneinstellung (innerhalb der Grenzen). */
class RetentionPolicy
{
    /** @return array<string, array{days: ?int, default: ?int, min: int, max: int}> */
    public function forCurrentTenant(): array
    {
        $override = (array) (TenantSetting::query()->where('key', 'retention')->value('value') ?? []);

        return $this->merge($override);
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, array{days: ?int, default: ?int, min: int, max: int}>
     */
    public function merge(array $override): array
    {
        $out = [];
        foreach ((array) config('retention.kinds') as $kind => $cfg) {
            $days = array_key_exists($kind, $override) ? $override[$kind] : $cfg['days'];
            $out[$kind] = ['days' => $days === null ? null : (int) $days, 'default' => $cfg['days'], 'min' => (int) $cfg['min'], 'max' => (int) $cfg['max']];
        }

        return $out;
    }

    /** @param  array<string, mixed>  $values */
    public function validate(array $values): array
    {
        $kinds = (array) config('retention.kinds');
        $clean = [];
        foreach ($values as $kind => $days) {
            if (! isset($kinds[$kind])) {
                throw ValidationException::withMessages(['retention' => __('retention.unknown_kind', ['kind' => $kind])]);
            }
            if ($days === null) {
                if ($kind !== 'service_requests') {
                    throw ValidationException::withMessages(["retention.$kind" => __('retention.cannot_disable')]);
                }
                $clean[$kind] = null;

                continue;
            }
            if (! is_int($days) || $days < $kinds[$kind]['min'] || $days > $kinds[$kind]['max']) {
                throw ValidationException::withMessages(["retention.$kind" => __('retention.out_of_range', ['min' => $kinds[$kind]['min'], 'max' => $kinds[$kind]['max']])]);
            }
            $clean[$kind] = $days;
        }

        return $clean;
    }
}
