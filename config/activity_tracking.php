<?php

/*
|--------------------------------------------------------------------------
| Automatic activity logging (App\Providers\ActivityLogServiceProvider)
|--------------------------------------------------------------------------
|
| Every create / update / delete of an App\Models\* record made by a logged-in
| user (web panel or app API) is written to the activity log, together with the
| user, their IP and what changed. Models that already use Spatie's
| LogsActivity trait keep their own logging and are skipped here.
|
*/

return [

    'enabled' => env('ACTIVITY_TRACKING_ENABLED', true),

    // Also log changes made by scheduled commands / queues (shown as "System").
    'log_console' => env('ACTIVITY_TRACKING_LOG_CONSOLE', false),

    // Models never logged automatically (noisy or technical).
    'exclude_models' => [
        App\Models\ActivityLog::class,
        App\Models\DeviceTokens::class,
        App\Models\WebhookEvent::class,
        App\Models\WebhookEvents::class,
        App\Models\PaymentAttempt::class,
        App\Models\Cart::class,
        App\Models\Wishlist::class,
        App\Models\StockMovement::class,
    ],

    // Columns never stored in the log.
    'ignore_attributes' => [
        'created_at', 'updated_at', 'deleted_at',
        'remember_token', 'email_verified_at',
    ],

    // Columns whose value is hidden: the log only says they changed.
    'mask_attributes' => [
        'password', 'otp', 'otp_expiry', 'token', 'api_token', 'access_token', 'refresh_token',
        'fcm_token', 'device_token', 'secret', 'razorpay_signature', 'account_number', 'ifsc_code',
        'aadhar_number', 'aadhaar_number', 'pan_number',
    ],

    // Long text values are cut to this many characters.
    'max_value_length' => 300,

    // Log logins / logouts / failed logins on these guards.
    'auth_guards' => ['staff_web', 'staff_api'],
];
