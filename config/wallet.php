<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Wallet Operating Mode
    |--------------------------------------------------------------------------
    | 'sandbox': generates valid-structured .pkpass archives (unsigned/mock sig
    | when certs are absent) & preview JWTs for local testing without Apple/Google
    | credentials.
    | 'production': requires Apple Pass Type .p12 + WWDR & Google Service Account.
    */
    'mode' => env('WALLET_MODE', 'sandbox'),

    'apple' => [
        'pass_type_identifier' => env('APPLE_PASS_TYPE_ID', 'pass.com.walaapass.loyalty'),
        'team_identifier' => env('APPLE_TEAM_ID', 'TEAMID1234'),
        'organization_name' => env('APPLE_ORG_NAME', 'WalaaPass'),
        'cert_path' => env('APPLE_CERT_PATH', storage_path('app/wallet/certs/pass.p12')),
        'cert_password' => env('APPLE_CERT_PASSWORD', ''),
        'wwdr_path' => env('APPLE_WWDR_PATH', storage_path('app/wallet/certs/AppleWWDRCA.pem')),
        'apns_production' => env('APPLE_APNS_PRODUCTION', true),
        'max_locations' => 10,
    ],

    'google' => [
        'issuer_id' => env('GOOGLE_WALLET_ISSUER_ID', '3388000000022222222'),
        'service_account_path' => env('GOOGLE_SERVICE_ACCOUNT_PATH', storage_path('app/wallet/certs/google-service-account.json')),
        'origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('GOOGLE_WALLET_ORIGINS', 'http://localhost,http://loyalty-wallet.test'))))),
        'daily_notify_limit' => 3,
    ],
];
