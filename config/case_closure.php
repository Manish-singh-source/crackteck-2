<?php

$list = fn (string $key, string $default = '') => array_values(array_filter(array_map('trim', explode(',', (string) env($key, $default)))));

return [
    /*
    | Who may APPROVE or REJECT a cancel/close request (any CRM staff member may raise one).
    | If approver_staff_ids is set, ONLY those staff IDs can approve, and approver_roles is ignored.
    | Otherwise any active staff member whose staff_role is in approver_roles can approve.
    */
    'approver_roles' => $list('CASE_CLOSURE_APPROVER_ROLES', 'admin,staff'),
    'approver_staff_ids' => array_map('intval', $list('CASE_CLOSURE_APPROVER_IDS')),

    // Maker-checker: the person who raised a request cannot approve it themselves.
    'allow_self_approval' => (bool) env('CASE_CLOSURE_ALLOW_SELF_APPROVAL', false),

    'cancel_reasons' => [
        'customer_request' => 'Customer requested cancellation',
        'duplicate' => 'Duplicate request',
        'not_serviceable' => 'Not serviceable / out of scope',
        'customer_unreachable' => 'Customer unreachable',
        'payment_issue' => 'Payment issue',
        'other' => 'Other',
    ],

    'close_reasons' => [
        'resolved_offline' => 'Resolved outside the system',
        'customer_unreachable' => 'Customer unreachable after follow-ups',
        'no_issue_found' => 'No issue found',
        'warranty_rejected' => 'Warranty / AMC claim rejected',
        'customer_declined_quote' => 'Customer declined quotation',
        'other' => 'Other',
    ],
];
