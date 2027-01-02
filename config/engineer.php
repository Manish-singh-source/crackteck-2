<?php

return [
    // A case cannot be completed until the customer has signed and rated the visit.
    // Switch on only after the new app build is on every engineer's phone: older builds cannot capture it.
    'require_customer_signoff' => (bool) env('ENGINEER_REQUIRE_CUSTOMER_SIGNOFF', false),
];
