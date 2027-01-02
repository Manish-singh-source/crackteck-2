<?php

// Customer App: support contacts, FAQs / troubleshooting guides, legal texts and limits.
return [
    'support' => [
        'phone' => env('SUPPORT_PHONE', env('COMPANY_PHONE', '+91 9607 78 8836')),
        'whatsapp' => env('SUPPORT_WHATSAPP', '919607788836'),
        'email' => env('SUPPORT_EMAIL', env('COMPANY_EMAIL', 'info@srbcomputers.com')),
        'hours' => env('SUPPORT_HOURS', 'Monday to Saturday, 10 AM to 7 PM'),
    ],

    // Highest order value accepted as Cash on Delivery. 0 = no limit.
    'cod_limit' => (float) env('CUSTOMER_COD_LIMIT', 0),

    // Confirm app orders and give them to the least busy engineer / delivery man without office action.
    'auto_assign' => (bool) env('CUSTOMER_AUTO_ASSIGN', true),
    // Days until the expected delivery date of an app order.
    'delivery_days' => (int) env('CUSTOMER_DELIVERY_DAYS', 5),

    'disclaimer_version' => '2026-12',
    'disclaimers' => [
        'signup_data_loss' => 'SRB Computers is not responsible for loss of data on any device during diagnosis, repair or maintenance. Please keep a backup of your important data before handing over a device.',
        'pickup_data_loss' => 'Please back up your data before the device is picked up. Repair work such as formatting, part replacement or testing can erase data, and SRB Computers is not responsible for any data loss.',
    ],

    'faqs' => [
        ['category' => 'Troubleshooting', 'question' => 'My computer or laptop does not turn on', 'answer' => "1. Check that the charger and power cable are firmly connected and the socket works.\n2. For a laptop, remove the charger and battery (if removable), hold the power button for 30 seconds, then try again.\n3. Disconnect all USB devices and external drives.\n4. If there is still no light or sound, book a repair."],
        ['category' => 'Troubleshooting', 'question' => 'My system is very slow', 'answer' => "1. Restart the computer.\n2. Keep at least 15% of the system drive free.\n3. Disable unwanted programs from Startup.\n4. Run a full antivirus scan.\n5. If it is still slow, book a maintenance visit to check the disk and memory."],
        ['category' => 'Troubleshooting', 'question' => 'No internet or Wi-Fi connection', 'answer' => "1. Restart the router and wait two minutes.\n2. Check whether other devices can connect.\n3. Forget the Wi-Fi network on your device and join it again.\n4. Check that the cable to the router is connected."],
        ['category' => 'Troubleshooting', 'question' => 'Printer is not printing', 'answer' => "1. Check paper, ink or toner.\n2. Clear any pending print jobs.\n3. Restart the printer and the computer.\n4. Make sure the correct printer is selected as default."],
        ['category' => 'Troubleshooting', 'question' => 'CCTV camera shows no video', 'answer' => "1. Check the camera power supply and cable ends.\n2. Restart the recorder (DVR / NVR).\n3. Check that the channel is enabled.\n4. If one camera only is affected, raise a service request."],
        ['category' => 'Services', 'question' => 'How do I book a repair?', 'answer' => 'Open Home, choose the service, add your device and address, pick a date and time, and submit. You can follow the status under My service request.'],
        ['category' => 'Services', 'question' => 'Can I change the visit date?', 'answer' => 'Yes. Open the service request or AMC visit and choose Reschedule, at least a few hours before the visit.'],
        ['category' => 'Orders', 'question' => 'How do I cancel an order?', 'answer' => 'Open My product orders, choose the order and tap Cancel. Orders that are already delivered can be returned if the product is returnable.'],
        ['category' => 'AMC', 'question' => 'How do I raise a breakdown request under AMC?', 'answer' => 'Open My AMC Service, choose the contract and tap Raise service request. You can raise requests as often as your contract allows.'],
    ],
];
