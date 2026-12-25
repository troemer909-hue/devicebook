<?php

/** Validierungstexte (Glossar: docs/glossar.md). Bezeichnungen der Felder unter 'attributes'. */
return [
    'accepted' => ':attribute alanı kabul edilmelidir.',
    'array' => ':attribute alanı bir liste olmalıdır.',
    'boolean' => ':attribute alanı doğru veya yanlış olmalıdır.',
    'confirmed' => ':attribute onayı eşleşmiyor.',
    'date' => ':attribute alanı geçerli bir tarih olmalıdır.',
    'email' => ':attribute alanı geçerli bir e-posta adresi olmalıdır.',
    'exists' => 'Seçilen :attribute geçersiz.',
    'in' => 'Seçilen :attribute geçersiz.',
    'integer' => ':attribute alanı tam sayı olmalıdır.',
    'regex' => ':attribute biçimi geçersiz.',
    'required' => ':attribute alanı zorunludur.',
    'string' => ':attribute alanı metin olmalıdır.',
    'unique' => ':attribute zaten kullanılıyor.',
    'uuid' => ':attribute alanı geçerli bir kimlik olmalıdır.',
    'after' => ':attribute alanı :date tarihinden sonra olmalıdır.',
    'url' => ':attribute alanı geçerli bir adres olmalıdır.',
    'max' => [
        'string' => ':attribute alanı en fazla :max karakter olabilir.',
        'array' => ':attribute alanı en fazla :max öğe içerebilir.',
    ],
    'min' => [
        'string' => ':attribute alanı en az :min karakter olmalıdır.',
        'array' => ':attribute alanı en az :min öğe içermelidir.',
    ],
    'attributes' => [
        'email' => 'e-posta adresi',
        'password' => 'parola',
        'name' => 'ad',
        'code' => 'kod',
        'locale' => 'dil',
        'reason' => 'gerekçe',
        'expires_at' => 'bitiş zamanı',
        'organization_ids' => 'müşteriler',
        'roles' => 'roller',
        'role' => 'rol',
        'status' => 'durum',
        'slug' => 'tanımlayıcı',
        'plan' => 'lisans paketi',
    ],
];
