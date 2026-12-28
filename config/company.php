<?php

// Company details printed on formal documents (job sheet). Empty values are not printed.
return [
    'name' => env('COMPANY_NAME', 'SRB Computers'),
    'address' => env('COMPANY_ADDRESS', 'Gala No.5, Sheetal Swapna Industrial Estate, Sativali Road, Bhoidapada, Vasai East, Palghar - 401208'),
    'phone' => env('COMPANY_PHONE', '+91 9607 78 8836'),
    'email' => env('COMPANY_EMAIL', 'info@srbcomputers.com'),
    'gstin' => env('COMPANY_GSTIN'),
    'logo' => 'frontend-assets/images/logo/header-logo.png', // inside public/
];
