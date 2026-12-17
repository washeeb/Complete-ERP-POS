<?php

/*
 * Licensing (2026-10-15). Licences are signed by the vendor with an Ed25519 private key that never ships;
 * installations verify them offline with the public keys below. The production public key is part of the code on
 * purpose: a key read from .env could be swapped for a home-made one. Development keys are honoured only in
 * development builds (no signed release manifest present).
 */
return [
    // kid => base64 Ed25519 public key. Add the output of `php artisan license:keygen` here before the first release.
    'public_keys' => [
        // SyncLytics' signing key (created 2026-10-12; the private half is kept offline, never in the repository).
        'syn-2026-1' => 'ZqIAUk+2GZnXxbcj6I4Uapc7HGtUdQRdqEhwz3YydZY=',
    ],

    // Development / test signing key (public part only). Ignored in release builds.
    'dev_public_key' => env('LICENSE_DEV_PUBLIC_KEY'),

    // Vendor side (vendor only): this installation acts as the licence server.
    'server' => [
        'enabled' => (bool) env('LICENSE_SERVER', false),
        'private_key_path' => env('LICENSE_PRIVATE_KEY_PATH'), // outside the repository, readable only by the server user
        'kid' => env('LICENSE_KID'),
        'url' => env('LICENSE_SERVER_URL'), // the address installations check in with (default: APP_URL)
        'staff' => env('LICENSE_VENDOR_STAFF', ''),
        'payment_details' => env('LICENSE_PAYMENT_DETAILS', ''), // printed on licence invoices (bank and MoMo numbers; | starts a new line) // e-mails of SyncLytics staff who may print licences and invoices on the licence server besides owners
    ],

    // Licence server only: SyncLytics SMS and WhatsApp credit for clients (owner 2026-12-13). Off until SyncLytics has
    // its own provider accounts; the client's own provider account works without it.
    'messages' => [
        'enabled' => (bool) env('MESSAGE_CREDIT', false),
        'sms_provider' => env('MESSAGE_CREDIT_SMS_PROVIDER'), // hubtel | arkesel | mnotify
        'sms_keys' => array_filter(['client_id' => env('MESSAGE_CREDIT_SMS_CLIENT_ID'), 'client_secret' => env('MESSAGE_CREDIT_SMS_SECRET'),
            'api_key' => env('MESSAGE_CREDIT_SMS_API_KEY')]),
        'sms_sender' => env('MESSAGE_CREDIT_SMS_SENDER', 'SyncLytics'), // used unless the client's own name was approved
        'whatsapp' => array_filter(['phone_number_id' => env('MESSAGE_CREDIT_WA_PHONE_ID'), 'access_token' => env('MESSAGE_CREDIT_WA_TOKEN')]),
        'whatsapp_template' => env('MESSAGE_CREDIT_WA_TEMPLATE', 'client_message'), // body "{{1}}: {{2}}" (the client's name, the message)
        'whatsapp_language' => env('MESSAGE_CREDIT_WA_LANGUAGE', 'en'),
    ],

    'warn_days' => 30, // banner before expiry
];
