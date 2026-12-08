# Laravel iFirma

[![tests](https://github.com/beziworld/laravel-ifirma/actions/workflows/tests.yml/badge.svg)](https://github.com/beziworld/laravel-ifirma/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/beziworld/laravel-ifirma.svg)](https://packagist.org/packages/beziworld/laravel-ifirma)
[![License](https://img.shields.io/packagist/l/beziworld/laravel-ifirma.svg)](LICENSE.md)

[iFirma](https://www.ifirma.pl) API client for Laravel: HMAC-signed requests, domestic VAT invoices, invoice list,
correction invoices, proforma invoices with conversion to VAT invoices, PDF, e-mail delivery, payment registration,
KSeF submission with status and number readback, bills for non-VAT sales and API limits.

[Polska wersja dokumentacji](README.pl.md)

## Installation

```bash
composer require beziworld/laravel-ifirma
php artisan vendor:publish --tag=ifirma-config   # optional
```

```dotenv
IFIRMA_LOGIN=your-login                 # user with the "super konto" role
IFIRMA_INVOICE_KEY=EAB0D8ACF3308F3B     # key "faktura" (Settings > API)
IFIRMA_BILL_KEY=                        # key "rachunek", for bills
IFIRMA_SUBSCRIBER_KEY=                  # key "abonent", for limits
```

## Issue an invoice

```php
use Beziworld\IFirma\Data\Contractor;
use Beziworld\IFirma\Data\InvoiceRequest;
use Beziworld\IFirma\Data\Position;
use Beziworld\IFirma\Facades\IFirma;

$id = IFirma::createInvoice(new InvoiceRequest(
    contractor: new Contractor('ACME Sp. z o.o.', '00-001', 'Warszawa', nip: '5261040828', street: 'Prosta 1', email: 'faktury@acme.pl'),
    positions: [
        new Position('Website development', unitPrice: 6150.00, quantity: 1, vatRate: 0.23),
        new Position('Training', unitPrice: 500.00, vatRate: null),     // VAT exempt
    ],
    issueDate: now(),
    paymentDate: now()->addDays(14),
    paymentMethod: 'PRZ',                                              // transfer; GTK cash, KAR card, P24, TPA, ...
    calculateFrom: 'BRT',                                             // prices are gross; "NET" for net prices
));

IFirma::sendByEmail($id);
IFirma::sendToKsef($id);
$pdf = IFirma::pdf($id);
```

## Corrections, proformas and KSeF

```php
use Beziworld\IFirma\Data\{CorrectionPosition, CorrectionRequest, ProformaRequest};

// Correction: list every line of the corrected invoice as it should be; removed lines keep quantity 0.
$correctionId = IFirma::createCorrection('12/2026', new CorrectionRequest(
    reason: 'ZWR_SPRZ_TOW',                // OBOW_RABAT, ZWR_NAB_KWOT, ZWR_NAB_ZAL, PODW_CENY, POMYLKI
    positions: [new CorrectionPosition('Website development', 6150.00, quantity: 0)],
    issueDate: now(),
));
IFirma::correction($correctionId);           // data; correctionPdf() for the PDF
IFirma::sendToKsef($correctionId, 'fakturakraj/korekta');

// Proforma and the VAT invoice issued from it.
$proformaId = IFirma::createProforma(new ProformaRequest($contractor, $positions, now(), orderNumber: 'ORD/7'));
IFirma::sendByEmail($proformaId, kind: 'fakturaproformakraj');
IFirma::proformas(from: now()->startOfMonth());
$invoiceId = IFirma::createInvoiceFromProforma($proformaId);
IFirma::findByOrderNumber('ORD/7');

// KSeF status and number reported by iFirma.
$state = IFirma::ksefState($invoiceId);     // KsefState: status ("PRZYJETA"), number, isAccepted()
```

iFirma does not offer webhooks, a KSeF UPO download, sending corrections by e-mail or reading registered payments
(only `Zaplacono` on the invoice list), so the package does not provide them.

## Other operations

```php
IFirma::invoices(from: now()->startOfMonth(), filters: ['status' => 'nieoplacone']);   // includes KsefNumer, KsefStatus
IFirma::invoice('12/2026');                       // by identifier or number
IFirma::registerPayment('12/2026', 246.00);       // payment for a domestic invoice
IFirma::limit();                                  // ['used' => 12, 'granted' => 1000]
IFirma::createBill([...]);                        // rachunekkraj payload, key "rachunek"
IFirma::call('POST', 'fakturawdt.json', 'faktura', [...]);   // any other resource, signed with the given key
```

## Testing your application

`IFirma::fake()` replaces iFirma responses with canned ones, so the real client, HMAC signing and data objects run
in your tests without network access. Assertions see only requests sent to iFirma.

```php
use Beziworld\IFirma\Facades\IFirma;

IFirma::fake();                                                       // invoice 1244512 accepted by KSeF, PDF, lists, limit
IFirma::fake(['fakturakraj/*' => ['response' => ['Kod' => 0, 'KsefStatus' => 'ODRZUCONA']]]);  // override any resource

$this->post('/orders/7/invoice');

IFirma::assertInvoiceCreated(fn (array $body) => $body['Kontrahent']['NIP'] === '5261040828');
IFirma::assertCorrectionCreated('1244512', fn (array $body) => $body['PowodKorekty'] === 'ZWR_SPRZ_TOW');
IFirma::assertSentToKsef('1244512');
IFirma::assertSent(fn (Illuminate\Http\Client\Request $request) => $request->method() === 'GET');
IFirma::assertSentCount(3);
IFirma::assertNothingSent();
```

## Reliability and diagnostics

- **Retries:** connection errors, HTTP 429 and 5xx responses of read-only requests (invoice data, lists, PDF files,
  KSeF state, limits) are retried with an exponential delay (`IFIRMA_RETRY_ATTEMPTS=3`, `IFIRMA_RETRY_SLEEP=200` ms,
  `1` disables it). Issuing invoices, corrections and proformas, converting a proforma, sending e-mails,
  registering payments and submitting to KSeF are never repeated, because iFirma has no idempotency key.
- **Logging:** set `IFIRMA_LOG_CHANNEL` to a log channel to record the method, URL, status and duration of every
  request. Bodies, headers (including the HMAC signature) and credentials are never logged.
- **Health check:** `php artisan ifirma:ping` verifies the credentials with a read-only request (the API limit with
  the "abonent" key, otherwise today's invoice list).
- **About:** `php artisan about` shows whether the login and each API key are set and the log channel.

## Exceptions

`ApiException` exposes the iFirma response code through `iFirmaCode()` (201 validation, 400-403 authentication,
500 missing permission), plus `isValidationError()` and `isAuthenticationError()`. iFirma reports most errors with
HTTP 200 and a non-zero `Kod`, which the client turns into exceptions.

## Development

```bash
composer install
composer ci   # pint --test, phpstan (level 8), pest
```

## Author

Created and maintained by **Kamil Ćwiertnia**, [beziworld.eu](https://beziworld.eu).

- E-mail: [biuro@beziworld.eu](mailto:biuro@beziworld.eu)
- Issues: [GitHub issues](https://github.com/beziworld/laravel-ifirma/issues)

Need an invoicing or KSeF integration? Get in touch through [beziworld.eu](https://beziworld.eu).

### Other packages by the author

[laravel-ksef](https://github.com/beziworld/laravel-ksef) ·
[laravel-fakturownia](https://github.com/beziworld/laravel-fakturownia) ·
[laravel-infakt](https://github.com/beziworld/laravel-infakt) ·
[laravel-wfirma](https://github.com/beziworld/laravel-wfirma)

## License

MIT. See [LICENSE.md](LICENSE.md). This package is not affiliated with iFirma.
