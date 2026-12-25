<?php

/** Validierungstexte (Glossar: docs/glossar.md). Bezeichnungen der Felder unter 'attributes'. */
return [
    'accepted' => 'The :attribute field must be accepted.',
    'array' => 'The :attribute field must be a list.',
    'boolean' => 'The :attribute field must be true or false.',
    'confirmed' => 'The :attribute confirmation does not match.',
    'date' => 'The :attribute field must be a valid date.',
    'email' => 'The :attribute field must be a valid email address.',
    'exists' => 'The selected :attribute is invalid.',
    'in' => 'The selected :attribute is invalid.',
    'integer' => 'The :attribute field must be an integer.',
    'regex' => 'The :attribute format is invalid.',
    'required' => 'The :attribute field is required.',
    'string' => 'The :attribute field must be text.',
    'unique' => 'The :attribute has already been taken.',
    'uuid' => 'The :attribute field must be a valid ID.',
    'after' => 'The :attribute field must be a date after :date.',
    'url' => 'The :attribute field must be a valid address.',
    'max' => [
        'string' => 'The :attribute field must not be longer than :max characters.',
        'array' => 'The :attribute field must not have more than :max items.',
    ],
    'min' => [
        'string' => 'The :attribute field must be at least :min characters.',
        'array' => 'The :attribute field must have at least :min items.',
    ],
    'attributes' => [
        'email' => 'email address',
        'password' => 'password',
        'name' => 'name',
        'code' => 'code',
        'locale' => 'language',
        'reason' => 'reason',
        'expires_at' => 'expiry time',
        'organization_ids' => 'customers',
        'roles' => 'roles',
        'role' => 'role',
        'status' => 'status',
        'slug' => 'identifier',
        'plan' => 'license package',
    ],
];
