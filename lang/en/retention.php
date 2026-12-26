<?php

return [
    'unknown_kind' => 'Unknown kind: :kind',
    'cannot_disable' => 'This period cannot be switched off.',
    'out_of_range' => 'Allowed: :min to :max days.',
    'grace_range' => 'The wind-down period must be :min to :max days.',
    'already_ending' => 'The contract end has already been reported.',
    'not_ending' => 'No contract end has been reported for this customer.',
    'needs_all_customers' => 'Erasure requires access to all customers.',
    'grace_running' => 'The wind-down period runs until :date. Until then only reading and export are possible.',
    'confirm_mismatch' => 'The name entered does not match the customer name.',
    'blocked' => 'Erasure is blocked while open requests, warranties or active devices exist.',
    'deleted_user' => 'Deleted user',
    'read_only' => 'This customer is in its wind-down period: read and export only.',
    'blockers' => [
        'open_service_requests' => 'Open service requests',
        'open_warranty_claims' => 'Open warranty claims',
        'running_warranties' => 'Running warranties',
        'active_devices' => 'Active devices (hand over or decommission)',
    ],
];
