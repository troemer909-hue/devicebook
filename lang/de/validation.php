<?php

/** Validierungstexte (Glossar: docs/glossar.md). Bezeichnungen der Felder unter 'attributes'. */
return [
    'accepted' => 'Das Feld :attribute muss akzeptiert werden.',
    'array' => 'Das Feld :attribute muss eine Liste sein.',
    'boolean' => 'Das Feld :attribute muss wahr oder falsch sein.',
    'confirmed' => 'Die Bestätigung für :attribute stimmt nicht überein.',
    'date' => 'Das Feld :attribute muss ein gültiges Datum sein.',
    'email' => 'Das Feld :attribute muss eine gültige E-Mail-Adresse sein.',
    'exists' => 'Der gewählte Wert für :attribute ist ungültig.',
    'in' => 'Der gewählte Wert für :attribute ist ungültig.',
    'integer' => 'Das Feld :attribute muss eine ganze Zahl sein.',
    'regex' => 'Das Format von :attribute ist ungültig.',
    'required' => 'Das Feld :attribute ist erforderlich.',
    'string' => 'Das Feld :attribute muss ein Text sein.',
    'unique' => 'Der Wert für :attribute ist bereits vergeben.',
    'uuid' => 'Das Feld :attribute muss eine gültige ID sein.',
    'after' => 'Das Feld :attribute muss ein Datum nach :date sein.',
    'url' => 'Das Feld :attribute muss eine gültige Adresse sein.',
    'max' => [
        'string' => 'Das Feld :attribute darf höchstens :max Zeichen haben.',
        'array' => 'Das Feld :attribute darf höchstens :max Einträge haben.',
    ],
    'min' => [
        'string' => 'Das Feld :attribute muss mindestens :min Zeichen haben.',
        'array' => 'Das Feld :attribute muss mindestens :min Einträge haben.',
    ],
    'attributes' => [
        'email' => 'E-Mail-Adresse',
        'password' => 'Passwort',
        'name' => 'Name',
        'code' => 'Code',
        'locale' => 'Sprache',
        'reason' => 'Begründung',
        'expires_at' => 'Ablaufzeit',
        'organization_ids' => 'Kunden',
        'roles' => 'Rollen',
        'role' => 'Rolle',
        'status' => 'Status',
        'slug' => 'Kennung',
        'plan' => 'Lizenzpaket',
    ],
];
