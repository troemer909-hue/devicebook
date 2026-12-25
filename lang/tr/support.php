<?php

/** Support-Zugriff (DB-026). */
return [
    'read_only' => 'Destek erişimi sırasında yalnızca okuma istekleri kabul edilir.',
    'not_open' => 'Bu istek artık açık değil.',
    'already_open' => 'Bu kiracı için zaten açık bir isteğiniz veya onayınız var.',
    'duration_too_long' => 'Süre en fazla :max dakika olabilir.',
    'not_available' => 'Bu onay kullanılamıyor veya süresi doldu.',
    'tenant_inactive' => 'Askıya alınmış bir kiracı için destek erişimi istenemez.',
    'mail' => [
        'subject' => 'İstek: kiracınıza destek erişimi',
        'line' => 'Platform yönetimi, kiracınıza süreyle sınırlı ve salt okunur erişim istiyor.',
        'reason' => 'Gerekçe: :reason',
        'ticket' => 'Kayıt: :ticket',
        'duration' => 'İstenen süre: :minutes dakika',
        'hint' => 'Onayınız olmadan hiçbir şey olmaz. Her erişim kaydınıza işlenir ve onayı istediğiniz zaman geri alabilirsiniz.',
        'action' => 'İsteği incele',
    ],
];
