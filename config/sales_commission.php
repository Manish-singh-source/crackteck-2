<?php

return [
    // Default commission (% of the deal value before tax) for a salesperson without their own rate.
    'default_percent' => (float) env('SALES_COMMISSION_PERCENT', 2),

    // Quotation statuses that count as a closed sale.
    'closed_statuses' => ['accepted', 'converted'],

    'payment_modes' => ['bank_transfer' => 'Bank transfer', 'upi' => 'UPI', 'cash' => 'Cash', 'cheque' => 'Cheque', 'salary' => 'With salary'],
];
