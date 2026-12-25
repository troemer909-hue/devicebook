<?php

return [
    'failed' => 'Die Anmeldung war nicht erfolgreich. Bitte Eingaben prüfen oder später erneut versuchen.',
    'reset_sent' => 'Wenn die Adresse bekannt ist, wurde eine E-Mail mit weiteren Schritten versendet.',
    'reset_failed' => 'Der Link ist ungültig oder abgelaufen. Bitte fordern Sie einen neuen an.',
    'reset_ok' => 'Das Passwort wurde gesetzt. Sie können sich jetzt anmelden.',
    'password_changed' => 'Das Passwort wurde geändert. Andere Sitzungen wurden beendet.',
    'mail' => [
        'greeting' => 'Guten Tag :name,',
        'reset' => [
            'subject' => 'Passwort zurücksetzen',
            'line' => 'Für Ihr Konto wurde das Zurücksetzen des Passworts angefordert.',
            'action' => 'Neues Passwort festlegen',
            'expire' => 'Der Link ist :minutes Minuten gültig.',
            'ignore' => 'Wenn Sie das nicht angefordert haben, ist keine Aktion nötig.',
        ],
        'invite' => [
            'subject' => 'Einladung zu DeviceBook',
            'line' => 'Sie wurden zu DeviceBook eingeladen. Legen Sie ein Passwort fest, um Ihr Konto zu aktivieren.',
            'action' => 'Konto aktivieren',
            'expire' => 'Der Link ist :minutes Minuten gültig.',
        ],
    ],
    'no_tenant' => 'Für diese Anfrage gibt es keinen Mandantenzugriff.',
    'mfa_invalid' => 'Der Code ist ungültig oder abgelaufen.',
    'mfa_session_required' => 'Bitte melden Sie sich zuerst mit Ihrem Passwort an.',
    'mfa_already_enabled' => 'Der zweite Faktor ist bereits aktiv.',
    'mfa_confirm_failed' => 'Die Bestätigung war nicht erfolgreich.',
    'mfa_required_by_role' => 'Ihre Rolle verlangt den zweiten Faktor. Er kann nicht ausgeschaltet werden.',
];
