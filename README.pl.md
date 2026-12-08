# Laravel iFirma

Klient API [iFirma](https://www.ifirma.pl) dla Laravela: żądania podpisane HMAC, faktury krajowe VAT, lista faktur,
faktury korygujące, faktury pro forma z wystawieniem faktury VAT, PDF, wysyłka e-mail, rejestracja wpłat, wysyłka
do KSeF z odczytem statusu i numeru KSeF, rachunki dla sprzedaży bez VAT i limity API.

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

## Korekty, pro formy i KSeF

```php
use Beziworld\IFirma\Data\{CorrectionPosition, CorrectionRequest, ProformaRequest};

// Korekta: podaj wszystkie pozycje korygowanej faktury po zmianie; usunięte pozycje mają ilość 0.
$korektaId = IFirma::createCorrection('12/2026', new CorrectionRequest(
    reason: 'ZWR_SPRZ_TOW',                // OBOW_RABAT, ZWR_NAB_KWOT, ZWR_NAB_ZAL, PODW_CENY, POMYLKI
    positions: [new CorrectionPosition('Wykonanie strony', 6150.00, quantity: 0)],
    issueDate: now(),
));
IFirma::sendToKsef($korektaId, 'fakturakraj/korekta');

// Pro forma i faktura VAT wystawiona na jej podstawie.
$proformaId = IFirma::createProforma(new ProformaRequest($kontrahent, $pozycje, now(), orderNumber: 'ZAM/7'));
$fakturaId = IFirma::createInvoiceFromProforma($proformaId);

// Status i numer KSeF zwracane przez iFirma.
IFirma::ksefState($fakturaId)->isAccepted();
```

iFirma nie udostępnia webhooków, pobierania UPO z KSeF, wysyłki korekt e-mailem ani odczytu zarejestrowanych wpłat
(tylko pole `Zaplacono` na liście faktur), więc pakiet ich nie obsługuje.

## Pozostałe operacje

```php
IFirma::invoices(from: now()->startOfMonth(), filters: ['status' => 'nieoplacone']);
IFirma::registerPayment('12/2026', 246.00);
IFirma::pdf($id);
IFirma::limit();
```

iFirma zgłasza większość błędów kodem `Kod` różnym od 0 przy odpowiedzi HTTP 200; pakiet zamienia je na wyjątki
`ApiException` z metodą `iFirmaCode()`.

## Testy w aplikacji

`IFirma::fake()` podmienia odpowiedzi iFirma na przygotowane, więc w testach działa prawdziwy klient, podpisy HMAC
i obiekty danych, bez połączenia z siecią. Asercje widzą tylko zapytania wysłane do iFirma.

```php
use Beziworld\IFirma\Facades\IFirma;

IFirma::fake();                                                       // faktura 1244512 przyjęta w KSeF, PDF, listy, limit
IFirma::fake(['fakturakraj/*' => ['response' => ['Kod' => 0, 'KsefStatus' => 'ODRZUCONA']]]);  // nadpisanie zasobu

IFirma::assertInvoiceCreated(fn (array $body) => $body['Kontrahent']['NIP'] === '5261040828');
IFirma::assertCorrectionCreated('1244512');
IFirma::assertSentToKsef('1244512');
IFirma::assertSentCount(3);
IFirma::assertNothingSent();
```

## Niezawodność i diagnostyka

- **Ponawianie:** błędy połączenia, HTTP 429 i 5xx zapytań tylko do odczytu (dane faktur, listy, PDF, status KSeF,
  limity) są ponawiane z rosnącym opóźnieniem (`IFIRMA_RETRY_ATTEMPTS=3`, `IFIRMA_RETRY_SLEEP=200` ms, `1` wyłącza).
  Wystawienie faktury, korekty i pro formy, wystawienie faktury z pro formy, wysyłka e-mail, rejestracja wpłaty
  i wysyłka do KSeF nigdy nie są powtarzane, bo iFirma nie ma klucza idempotencji.
- **Logi:** `IFIRMA_LOG_CHANNEL` wskazuje kanał logów, do którego trafia metoda, URL, status i czas każdego
  zapytania. Treść, nagłówki (w tym podpis HMAC) i dane dostępowe nigdy nie są logowane.
- **Sprawdzenie połączenia:** `php artisan ifirma:ping` weryfikuje dane dostępowe zapytaniem tylko do odczytu
  (limit API z kluczem „abonent”, w przeciwnym razie dzisiejsza lista faktur).
- **About:** `php artisan about` pokazuje, czy ustawiono login i poszczególne klucze API, oraz kanał logów.

## Autor

Pakiet tworzy i rozwija **Kamil Ćwiertnia**, [beziworld.eu](https://beziworld.eu), [biuro@beziworld.eu](mailto:biuro@beziworld.eu).
Potrzebujesz integracji fakturowania lub KSeF? Zapraszam do kontaktu przez [beziworld.eu](https://beziworld.eu).

## Licencja

MIT. Pakiet nie jest powiązany z iFirma.
