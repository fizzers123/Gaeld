<?php

return [

    // Timezone used for lesson display, day boundaries and streaks.
    'timezone' => env('RIDING_LESSONS_TIMEZONE', 'Europe/Zurich'),

    // Days until a lesson invoice is due.
    'invoice_due_days' => (int) env('RIDING_LESSONS_INVOICE_DUE_DAYS', 30),

    // Web Push (Phase 2): generate with `php artisan rl:vapid-keys`.
    'vapid' => [
        'public_key' => env('RIDING_LESSONS_VAPID_PUBLIC'),
        'private_key' => env('RIDING_LESSONS_VAPID_PRIVATE'),
        'subject' => env('RIDING_LESSONS_VAPID_SUBJECT', 'mailto:admin@example.com'),
    ],

    // Google Calendar sync (Phase 4).
    'google' => [
        'client_id' => env('RIDING_LESSONS_GOOGLE_CLIENT_ID'),
        'client_secret' => env('RIDING_LESSONS_GOOGLE_CLIENT_SECRET'),
    ],

];
