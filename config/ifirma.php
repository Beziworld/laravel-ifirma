<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Credentials
    |--------------------------------------------------------------------------
    |
    | Login of an iFirma user with the "super konto" role and the API keys
    | generated in Settings > API (hexadecimal strings). Each key authorises
    | a group of resources: "faktura" invoices, "rachunek" bills of non-VAT
    | sales, "abonent" the subscription (limits, accounting month).
    |
    */

    'login' => env('IFIRMA_LOGIN'),

    'keys' => [
        'faktura' => env('IFIRMA_INVOICE_KEY'),
        'rachunek' => env('IFIRMA_BILL_KEY'),
        'abonent' => env('IFIRMA_SUBSCRIBER_KEY'),
    ],

    'timeout' => (int) env('IFIRMA_TIMEOUT', 30),

];
