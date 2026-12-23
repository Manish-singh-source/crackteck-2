<?php

return [
    /*
    | Expected time (in hours) to complete a service case, counted from the
    | moment the case was created. A case that is still open after this time
    | is treated as overdue and triggers an alert.
    */
    'hours' => [
        'quick_service' => (int) env('SLA_QUICK_SERVICE_HOURS', 24),
        'installation' => (int) env('SLA_INSTALLATION_HOURS', 48),
        'repair' => (int) env('SLA_REPAIR_HOURS', 72),
        'repairing' => (int) env('SLA_REPAIR_HOURS', 72),
        'amc' => (int) env('SLA_AMC_HOURS', 72),
    ],

    // Used for any service type not listed above.
    'default_hours' => (int) env('SLA_DEFAULT_HOURS', 72),

    // A pickup waiting this many hours in one stage is flagged as stuck on the Pickup Requests board.
    'pickup_stuck_hours' => (int) env('SLA_PICKUP_STUCK_HOURS', 24),

    // Cases in these statuses are finished and are never overdue.
    'closed_statuses' => ['completed', 'cancelled', 'closed', 'inactive', 'expired'],

    // Staff with these roles do NOT receive overdue alerts (field roles).
    // Everyone else (admin / office staff using the CRM) is alerted.
    'alert_excluded_roles' => ['engineer', 'delivery_man', 'sales_person', 'customer'],

    // Complaint escalation: an open complaint not resolved within these hours (by priority)
    // is escalated automatically by `complaints:escalate`, and again after the same time at
    // each level, up to max_level.
    'complaint_resolution_hours' => [
        'critical' => (int) env('COMPLAINT_CRITICAL_HOURS', 4),
        'high' => (int) env('COMPLAINT_HIGH_HOURS', 24),
        'medium' => (int) env('COMPLAINT_MEDIUM_HOURS', 48),
        'low' => (int) env('COMPLAINT_LOW_HOURS', 72),
    ],
    'complaint_max_escalation_level' => 3,
];
