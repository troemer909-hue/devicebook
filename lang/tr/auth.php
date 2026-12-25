<?php

return [
    'failed' => 'Oturum açma başarısız oldu. Lütfen bilgilerinizi kontrol edin veya daha sonra tekrar deneyin.',
    'reset_sent' => 'Adres kayıtlıysa, sonraki adımları içeren bir e-posta gönderildi.',
    'reset_failed' => 'Bağlantı geçersiz veya süresi dolmuş. Lütfen yenisini isteyin.',
    'reset_ok' => 'Parola belirlendi. Şimdi oturum açabilirsiniz.',
    'password_changed' => 'Parola değiştirildi. Diğer oturumlar sonlandırıldı.',
    'mail' => [
        'greeting' => 'Merhaba :name,',
        'reset' => [
            'subject' => 'Parolayı sıfırla',
            'line' => 'Hesabınız için parola sıfırlama talep edildi.',
            'action' => 'Yeni parola belirle',
            'expire' => 'Bağlantı :minutes dakika geçerlidir.',
            'ignore' => 'Bunu siz talep etmediyseniz herhangi bir işlem gerekmez.',
        ],
        'invite' => [
            'subject' => 'DeviceBook daveti',
            'line' => 'DeviceBook\'a davet edildiniz. Hesabınızı etkinleştirmek için bir parola belirleyin.',
            'action' => 'Hesabı etkinleştir',
            'expire' => 'Bağlantı :minutes dakika geçerlidir.',
        ],
    ],
    'no_tenant' => 'Bu istek için kiracı erişimi yok.',
    'mfa_invalid' => 'Kod geçersiz veya süresi dolmuş.',
    'mfa_session_required' => 'Lütfen önce parolanızla oturum açın.',
    'mfa_already_enabled' => 'İkinci faktör zaten etkin.',
    'mfa_confirm_failed' => 'Doğrulama başarısız oldu.',
    'mfa_required_by_role' => 'Rolünüz ikinci faktörü gerektiriyor. Kapatılamaz.',
];
