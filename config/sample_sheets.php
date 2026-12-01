<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Sample Seeding Google Sheets Sync (Thu Thảo)
    |--------------------------------------------------------------------------
    |
    | Only bookings/KOCs/videos imported from these sample-seeding sheets belong
    | to the configured staff owner (and remain visible to managers/admins).
    |
    */

    'owner_email' => env('SAMPLE_SHEETS_OWNER_EMAIL'),

    'owner_name' => env('SAMPLE_SHEETS_OWNER_NAME', 'Thu Thảo'),

    'schedule_time' => env('SAMPLE_SHEETS_SCHEDULE_TIME', '22:00'),

    'timezone' => env('SAMPLE_SHEETS_TIMEZONE', 'Asia/Ho_Chi_Minh'),

    'dashboard_cache_ttl' => (int) env('DASHBOARD_CACHE_TTL', 300),

    'sources' => [
        [
            'spreadsheet_id' => env('SAMPLE_SHEET_1_ID', '1_JgW0n65wKYWU2PtSiifhdaeMcFa-0g_x165vicMZC4'),
            'label' => 'Forest Hair · Hàng mẫu',
            'brand' => 'Forest Hair',
            'default_product' => 'Cặp gội xả',
        ],
        [
            'spreadsheet_id' => env('SAMPLE_SHEET_2_ID', '1j8Cl5j9-uW-iJxJyoMYVXj2wyOLBqqEeJzqwfB4tstc'),
            'label' => 'Yoneya · Hàng mẫu',
            'brand' => 'Yoneya',
            'default_product' => 'Kem ủ tóc',
        ],
    ],
];
