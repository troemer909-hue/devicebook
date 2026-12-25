<?php

return [
    'failed' => 'Sign-in was not successful. Please check your entries or try again later.',
    'reset_sent' => 'If the address is known, an email with further steps has been sent.',
    'reset_failed' => 'The link is invalid or has expired. Please request a new one.',
    'reset_ok' => 'The password has been set. You can now sign in.',
    'password_changed' => 'The password has been changed. Other sessions were ended.',
    'mail' => [
        'greeting' => 'Hello :name,',
        'reset' => [
            'subject' => 'Reset your password',
            'line' => 'A password reset was requested for your account.',
            'action' => 'Set a new password',
            'expire' => 'The link is valid for :minutes minutes.',
            'ignore' => 'If you did not request this, no action is needed.',
        ],
        'invite' => [
            'subject' => 'Invitation to DeviceBook',
            'line' => 'You have been invited to DeviceBook. Set a password to activate your account.',
            'action' => 'Activate account',
            'expire' => 'The link is valid for :minutes minutes.',
        ],
    ],
    'no_tenant' => 'There is no tenant access for this request.',
    'mfa_invalid' => 'The code is invalid or has expired.',
    'mfa_session_required' => 'Please sign in with your password first.',
    'mfa_already_enabled' => 'The second factor is already active.',
    'mfa_confirm_failed' => 'The confirmation was not successful.',
    'mfa_required_by_role' => 'Your role requires the second factor. It cannot be turned off.',
];
