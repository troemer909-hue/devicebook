<?php

/** Support-Zugriff (DB-026). */
return [
    'read_only' => 'Only read requests are allowed during support access.',
    'not_open' => 'This request is no longer open.',
    'already_open' => 'You already have an open request or approval for this tenant.',
    'duration_too_long' => 'The duration may be at most :max minutes.',
    'not_available' => 'This approval is unavailable or has expired.',
    'tenant_inactive' => 'Support access cannot be requested for a suspended tenant.',
    'mail' => [
        'subject' => 'Request: support access to your tenant',
        'line' => 'The platform administration asks for time-limited, read-only access to your tenant.',
        'reason' => 'Reason: :reason',
        'ticket' => 'Ticket: :ticket',
        'duration' => 'Requested duration: :minutes minutes',
        'hint' => 'Nothing happens without your approval. Every access is recorded in your log, and you can revoke the approval at any time.',
        'action' => 'Review request',
    ],
];
