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

    /*
    |--------------------------------------------------------------------------
    | Retries and logging
    |--------------------------------------------------------------------------
    |
    | Connection errors, HTTP 429 and 5xx responses of read-only requests
    | (invoice data, lists, PDF files, limits) are retried with an exponential
    | delay (attempts is the total number of tries, 1 disables retrying).
    | Requests that issue documents, send e-mails, register payments or
    | submit invoices to KSeF are never repeated, because iFirma offers no
    | idempotency key and a repeat could create a duplicate.
    |
    | Set a log channel to record the method, URL, status and duration of
    | every request. Bodies, headers (including the HMAC signature) and
    | credentials are never logged.
    |
    */

    'retry' => [
        'attempts' => (int) env('IFIRMA_RETRY_ATTEMPTS', 3),
        'sleep' => (int) env('IFIRMA_RETRY_SLEEP', 200),
    ],

    'log' => [
        'channel' => env('IFIRMA_LOG_CHANNEL'),
    ],

];
