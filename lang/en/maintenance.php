<?php

return [
    'plan_exists' => 'This device already has a maintenance plan for this requirement.',
    'requirement_unknown' => 'The deadline requirement does not belong to this device\'s type or model.',
    'requirement_kind' => 'This kind of deadline requirement is not planned as maintenance.',
    'no_approved_rule' => 'The requirement has no approved rule version yet.',
    'interval_time_invalid' => 'The individual time interval does not fit the rule (value and unit are required, and the rule must be time-based).',
    'interval_counter_invalid' => 'The individual counter interval does not fit the rule or is not greater than zero.',
    'interval_reason_required' => 'An individual interval needs a reason.',
    'checklist_unusable' => 'The checklist does not fit the device or has no approved version.',
    'assignee_unknown' => 'The assignee does not belong to this tenant.',
    'task_closed' => 'The task is already completed or cancelled.',
    'no_checklist' => 'The task has no checklist; results cannot be recorded.',
    'result_unknown' => 'The item does not belong to the checklist.',
    'result_required' => 'The item "{label}" is required.',
    'result_boolean' => 'Please answer yes or no.',
    'result_numeric' => 'Please enter a number.',
];
