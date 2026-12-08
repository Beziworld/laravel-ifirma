# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.1.0] - 2026-12-08

### Added

- Correction invoices (`createCorrection()`, `correction()`, `correctionPdf()`) and KSeF submission of corrections.
- Proforma invoices (`createProforma()`, `proforma()`, `proformaPdf()`, `proformas()`), conversion to a VAT invoice
  (`createInvoiceFromProforma()`) and lookup by order number (`findByOrderNumber()`).
- `ksefState()` with the KSeF status and number of an invoice.
- Optional document kind for `invoice()`, `pdf()` and `sendByEmail()`.
- `IFirma::fake()` with `assertSent()`, `assertNotSent()`, `assertSentCount()`, `assertNothingSent()`,
  `assertInvoiceCreated()`, `assertCorrectionCreated()` and `assertSentToKsef()` for application tests.
- Retries of connection errors, HTTP 429 and 5xx responses of read-only requests with an exponential delay
  (`ifirma.retry`).
- Optional request logging to a log channel without bodies, signatures or credentials (`ifirma.log.channel`).
- `ifirma:ping` command and an iFirma section in `php artisan about`.

## [1.0.0] - 2026-11-04

### Added

- Initial release.
