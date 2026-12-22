<?php

return [
    /*
    | Automatic CRM reports. Each covers the period that just ended:
    | daily = yesterday, weekly = last week (Mon–Sun), monthly = last month.
    */
    'enabled' => [
        'daily' => (bool) env('CRM_REPORT_DAILY', true),
        'weekly' => (bool) env('CRM_REPORT_WEEKLY', true),
        'monthly' => (bool) env('CRM_REPORT_MONTHLY', true),
    ],

    // Also email the report (PDF attached) to the recipients.
    'email' => (bool) env('CRM_REPORT_EMAIL', true),

    // Extra email addresses, comma separated, e.g. "owner@company.com,manager@company.com".
    'extra_emails' => array_filter(array_map('trim', explode(',', (string) env('CRM_REPORT_EMAILS', '')))),
];
