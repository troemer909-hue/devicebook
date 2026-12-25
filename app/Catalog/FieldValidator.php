<?php

namespace App\Catalog;

use App\Enums\FieldType;
use App\Models\DeviceTypeVersion;
use App\Models\FieldDefinition;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Erzeugt aus den Felddefinitionen einer Typversion Validierungsregeln und prüft Werte (Konzept 6.2).
 * Mit $enforceRequired = false fehlen Pflichtwerte nicht als Fehler; sie werden über missingRequired() als „unvollständig“ gemeldet
 * (Migration auf neue Typversionen, Konzept 7.4).
 */
class FieldValidator
{
    /** @return FieldDefinition[] nach Reihenfolge */
    public function fields(DeviceTypeVersion $version): array
    {
        return FieldDefinition::query()->where('device_type_version_id', $version->id)->orderBy('sort_order')->orderBy('key')->get()->all();
    }

    /** @param  FieldDefinition[]  $fields */
    public function rulesFor(array $fields, bool $enforceRequired = true): array
    {
        $rules = [];
        foreach ($fields as $f) {
            $own = $f->rules ?? [];
            $base = match ($f->type) {
                FieldType::Text => ['string', 'min:'.($own['min_length'] ?? 0), 'max:'.($own['max_length'] ?? 500)],
                FieldType::Integer => array_merge(['integer'], $this->range($own)),
                FieldType::Decimal => array_merge(['numeric'], $this->range($own), isset($own['decimals']) ? ['decimal:0,'.(int) $own['decimals']] : []),
                FieldType::Date => array_merge(['date_format:Y-m-d'], isset($own['min']) ? ['after_or_equal:'.$own['min']] : [], isset($own['max']) ? ['before_or_equal:'.$own['max']] : []),
                FieldType::Select => ['string', Rule::in($f->optionValues())],
                FieldType::Boolean => ['boolean'],
                FieldType::File, FieldType::Image, FieldType::Link => ['uuid'],
                FieldType::Multiselect => ['array', 'min:'.($own['min_items'] ?? 0), 'max:'.($own['max_items'] ?? 200)],
            };
            $rules[$f->key] = array_merge($f->required && $enforceRequired ? ['required'] : ['nullable'], $base);
            if ($f->type === FieldType::Boolean && $f->required && $enforceRequired) {
                $rules[$f->key] = ['present', 'boolean']; // „Nein“ ist ein gültiger Pflichtwert
            }
            if ($f->type === FieldType::Multiselect) {
                $rules[$f->key.'.*'] = ['string', 'distinct', Rule::in($f->optionValues())];
            }
        }

        return $rules;
    }

    /**
     * Prüft Werte und liefert die bereinigten Werte (Zahlen und Ja/Nein in ihrem Typ, leere Werte entfernt).
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     *
     * @throws ValidationException Fehler unter dem Schlüssel „values.<feld>“
     */
    public function validate(DeviceTypeVersion $version, array $values, bool $enforceRequired = true): array
    {
        $fields = $this->fields($version);
        $known = array_map(fn (FieldDefinition $f) => $f->key, $fields);
        $errors = [];
        foreach (array_diff(array_keys($values), $known) as $unknown) {
            $errors['values.'.$unknown] = [__('catalog.field_unknown', ['key' => $unknown])];
        }
        // Leere Werte gelten als „nicht gesetzt“ (bei Pflichtfeldern führt das zum Pflichtfehler)
        $values = array_filter($values, fn ($v) => ! ($v === null || $v === '' || $v === []));
        $validator = Validator::make($values, $this->rulesFor($fields, $enforceRequired), [], collect($fields)->mapWithKeys(fn ($f) => [$f->key => $f->label])->all());
        foreach ($validator->errors()->messages() as $key => $messages) {
            $errors['values.'.$key] = $messages;
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $out = [];
        foreach ($fields as $f) {
            $v = $values[$f->key] ?? null;
            if ($v === null || $v === '' || $v === []) {
                continue;
            }
            $out[$f->key] = match ($f->type) {
                FieldType::Integer => (int) $v,
                FieldType::Decimal => $v + 0,
                FieldType::Boolean => filter_var($v, FILTER_VALIDATE_BOOLEAN),
                FieldType::Multiselect => array_values($v),
                default => $v,
            };
        }

        return $out;
    }

    /** @param  array<string, mixed>  $values @return string[] Schlüssel fehlender Pflichtfelder */
    public function missingRequired(DeviceTypeVersion $version, array $values): array
    {
        return array_values(array_map(
            fn (FieldDefinition $f) => $f->key,
            array_filter($this->fields($version), fn (FieldDefinition $f) => $f->required && (! array_key_exists($f->key, $values) || $values[$f->key] === null || $values[$f->key] === '' || $values[$f->key] === [])),
        ));
    }

    private function range(array $own): array
    {
        return array_merge(isset($own['min']) ? ['min:'.$own['min']] : [], isset($own['max']) ? ['max:'.$own['max']] : []);
    }
}
