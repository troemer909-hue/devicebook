<?php

namespace App\Catalog\Migration;

use App\Catalog\FieldValidator;
use App\Models\DeviceTypeVersion;
use Illuminate\Validation\ValidationException;

/**
 * Plant die Migration eines Geräts auf eine neue Typversion, ohne etwas zu schreiben (Konzept 6.2): Werte bekannter, weiterhin gültiger
 * Felder werden übernommen; Werte entfernter Felder und Werte, die zur neuen Felddefinition nicht mehr passen (z. B. geänderter Feldtyp
 * oder Auswahlwert), werden archiviert statt verworfen; fehlende Pflichtwerte machen das Gerät „unvollständig“.
 */
class MigrationPlanner
{
    public function __construct(private readonly FieldValidator $validator) {}

    public function plan(DeviceRecord $device, DeviceTypeVersion $from, DeviceTypeVersion $to): DevicePlan
    {
        $oldFields = collect($this->validator->fields($from))->keyBy('key');
        $newKeys = collect($this->validator->fields($to))->pluck('key')->all();
        $archived = [];
        $carry = [];
        foreach ($device->values as $key => $value) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            if (in_array($key, $newKeys, true)) {
                $carry[$key] = $value;
            } else {
                $archived[$key] = $this->entry($oldFields->get($key), $key, 'removed', $value, []);
            }
        }
        // Werte prüfen, die nicht mehr zur neuen Felddefinition passen; sie wandern ins Archiv
        for ($i = 0; $i < 3; $i++) {
            try {
                $clean = $this->validator->validate($to, $carry, false);
                break;
            } catch (ValidationException $e) {
                $bad = [];
                foreach ($e->errors() as $path => $messages) {
                    $key = explode('.', substr($path, strlen('values.')))[0];
                    $bad[$key] = [...($bad[$key] ?? []), ...$messages];
                }
                foreach ($bad as $key => $messages) {
                    $archived[$key] = $this->entry($oldFields->get($key), $key, 'invalid', $carry[$key] ?? null, $messages);
                    unset($carry[$key]);
                }
            }
        }
        $clean ??= [];

        return new DevicePlan($device->id, $device->typeVersionId, $clean, array_values($archived), $this->validator->missingRequired($to, $clean));
    }

    /** @param  list<string>  $errors */
    private function entry(mixed $field, string $key, string $reason, mixed $value, array $errors): array
    {
        return ['key' => $key, 'label' => $field->label ?? $key, 'type' => $field?->type->value ?? 'text', 'reason' => $reason, 'value' => $value, 'errors' => $errors];
    }
}
