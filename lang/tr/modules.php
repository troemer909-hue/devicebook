<?php

/** Modulverwaltung (DB-022/023). */
return [
    'attribute' => 'modül',
    'unknown' => 'Böyle bir modül yok.',
    'core' => 'Çekirdek modüller her zaman etkindir ve değiştirilemez.',
    'not_licensed' => '“:module” modülü lisansınız kapsamında değil veya lisansın süresi doldu.',
    'service_only' => 'Bu modül yalnızca servis kuruluşları için kullanılabilir, kendi işletmenizde kullanılamaz.',
    'missing_dependencies' => 'Önce şu modüller etkinleştirilmelidir: :modules.',
    'has_dependents' => 'Modül hâlâ şunlar tarafından gerekiyor: :modules. Lütfen önce bunları devre dışı bırakın.',
    'names' => [
        'users' => 'Kullanıcılar',
        'organizations' => 'Müşteriler',
        'roles' => 'Roller',
        'audit' => 'Kayıt',
        'settings' => 'Ayarlar',
        'content' => 'İçerik',
        'support' => 'Destek erişimi',
        'platform' => 'Platform yönetimi',
    ],
    'reasons' => [
        'not_licensed' => 'Lisanslı değil',
        'service_only' => 'Yalnızca servis kuruluşları',
        'missing_dependencies' => 'Bağımlılıklar eksik',
    ],
];
