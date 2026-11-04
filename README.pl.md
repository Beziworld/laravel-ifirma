# Laravel iFirma

Klient API [iFirma](https://www.ifirma.pl) dla Laravela: żądania podpisane HMAC, faktury krajowe VAT, lista faktur,
PDF, wysyłka e-mail, rejestracja wpłat, wysyłka do KSeF, rachunki dla sprzedaży bez VAT i limity API.

[English documentation](README.md)

## Instalacja

```bash
composer require beziworld/laravel-ifirma
```

```dotenv
IFIRMA_LOGIN=login                      # użytkownik z rolą "super konto"
IFIRMA_INVOICE_KEY=EAB0D8ACF3308F3B     # klucz "faktura" (Ustawienia > API)
IFIRMA_BILL_KEY=                        # klucz "rachunek"
IFIRMA_SUBSCRIBER_KEY=                  # klucz "abonent"
```

## Wystawienie faktury

```php
use Beziworld\IFirma\Data\{Contractor, InvoiceRequest, Position};
use Beziworld\IFirma\Facades\IFirma;

$id = IFirma::createInvoice(new InvoiceRequest(
    contractor: new Contractor('ACME Sp. z o.o.', '00-001', 'Warszawa', nip: '5261040828', email: 'faktury@acme.pl'),
    positions: [new Position('Wykonanie strony', unitPrice: 6150.00, vatRate: 0.23)],
    issueDate: now(),
    paymentDate: now()->addDays(14),
));

IFirma::sendByEmail($id);
IFirma::sendToKsef($id);
```

## Pozostałe operacje

```php
IFirma::invoices(from: now()->startOfMonth(), filters: ['status' => 'nieoplacone']);
IFirma::registerPayment('12/2026', 246.00);
IFirma::pdf($id);
IFirma::limit();
```

iFirma zgłasza większość błędów kodem `Kod` różnym od 0 przy odpowiedzi HTTP 200; pakiet zamienia je na wyjątki
`ApiException` z metodą `iFirmaCode()`.

## Autor

Pakiet tworzy i rozwija **Kamil Ćwiertnia**, [beziworld.eu](https://beziworld.eu), [biuro@beziworld.eu](mailto:biuro@beziworld.eu).
Potrzebujesz integracji fakturowania lub KSeF? Zapraszam do kontaktu przez [beziworld.eu](https://beziworld.eu).

## Licencja

MIT. Pakiet nie jest powiązany z iFirma.
