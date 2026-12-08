<?php

declare(strict_types=1);

use Beziworld\IFirma\Data\Contractor;
use Beziworld\IFirma\Data\InvoiceRequest;
use Beziworld\IFirma\Data\Position;
use Beziworld\IFirma\Exceptions\ApiException;
use Beziworld\IFirma\Exceptions\InvalidConfiguration;
use Beziworld\IFirma\Facades\IFirma;
use Beziworld\IFirma\IFirmaConfig;
use Beziworld\IFirma\Support\Signature;
use Beziworld\IFirma\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('reproduces the HMAC test vector of the documentation', function (): void {
    expect(hash_hmac('sha1', '222222', (string) hex2bin('111111')))->toBe('cec153ee6350475f117a307111e2bd7d83034925')
        ->and(Signature::hmac('', '', '', '222222', '111111'))->toBe('cec153ee6350475f117a307111e2bd7d83034925');
});

it('signs the url without the query string', function (): void {
    expect(Signature::hmac(IFIRMA . 'faktury.json?dataOd=2026-11-01', 'jan', 'faktura', '', 'AB'))
        ->toBe(hash_hmac('sha1', IFIRMA . 'faktury.jsonjanfaktura', (string) hex2bin('AB')));
});

it('creates a signed invoice', function (): void {
    Http::fake([IFIRMA . 'fakturakraj.json' => Http::response(['response' => ['Kod' => 0, 'Informacja' => 'Faktura została pomyślnie dodana.', 'Identyfikator' => '1244512']])]);

    $id = IFirma::createInvoice(new InvoiceRequest(
        contractor: new Contractor('ACME Sp. z o.o.', '00-001', 'Warszawa', nip: '526-104-08-28', street: 'Prosta 1', email: 'faktury@acme.pl'),
        positions: [new Position('Usługa', 123.00, 2, 0.23, gtu: '12'), new Position('Szkolenie', 50.0, vatRate: null)],
        issueDate: new DateTimeImmutable('2026-11-04'),
        paymentDate: new DateTimeImmutable('2026-11-18'),
        bankAccount: '61109010140000071219812874',
    ));

    expect($id)->toBe('1244512');

    Http::assertSent(function (Request $request): bool {
        $expected = Signature::header('jan', Signature::hmac(IFIRMA . 'fakturakraj.json', 'jan', 'faktura', $request->body(), TestCase::INVOICE_KEY));
        $data = $request->data();

        return $request->hasHeader('Authentication', $expected)
            && $request->hasHeader('Content-Type', 'application/json; charset=UTF-8')
            && $data['LiczOd'] === 'BRT'
            && $data['SposobZaplaty'] === 'PRZ'
            && $data['DataSprzedazy'] === '2026-11-04'
            && $data['TerminPlatnosci'] === '2026-11-18'
            && $data['Numer'] === null
            && $data['Kontrahent']['NIP'] === '5261040828'
            && $data['Pozycje'][0]['StawkaVat'] === 0.23
            && $data['Pozycje'][0]['TypStawkiVat'] === 'PRC'
            && $data['Pozycje'][0]['GTU'] === '12'
            && $data['Pozycje'][1]['StawkaVat'] === null
            && $data['Pozycje'][1]['TypStawkiVat'] === 'ZW';
    });
});

it('reads, lists, downloads and sends invoices', function (): void {
    Http::fake([
        IFIRMA . 'fakturakraj/12_2026.json' => Http::response(['response' => ['Kod' => 0, 'PelnyNumer' => '12/2026']]),
        IFIRMA . 'fakturakraj/12_2026.pdf*' => Http::response('%PDF', 200, ['Content-Type' => 'application/pdf']),
        IFIRMA . 'faktury.json*' => Http::response(['response' => ['Kod' => 0, 'Wynik' => [['FakturaId' => 1, 'PelnyNumer' => '1/2026', 'KsefStatus' => 'PRZYJETA']]]]),
        IFIRMA . 'fakturakraj/send/12_2026.json' => Http::response(['response' => ['Kod' => 0]]),
    ]);

    expect(IFirma::invoice('12/2026')['PelnyNumer'])->toBe('12/2026')
        ->and(IFirma::pdf('12/2026', duplicate: true))->toBe('%PDF')
        ->and(IFirma::invoices(new DateTimeImmutable('2026-11-01'), filters: ['status' => 'nieoplacone'])[0]['KsefStatus'])->toBe('PRZYJETA');

    IFirma::sendByEmail('12/2026', 'jan@example.com');

    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), '.pdf?typ=dup') && $request->hasHeader('Accept', 'application/pdf'));
    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'faktury.json?dataOd=2026-11-01&strona=1&iloscNaStronie=20&status=nieoplacone')
        && $request->hasHeader('Authentication', Signature::header('jan', Signature::hmac(IFIRMA . 'faktury.json', 'jan', 'faktura', '', TestCase::INVOICE_KEY))));
    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'send/') && $request->data() === ['SkrzynkaEmailOdbiorcy' => 'jan@example.com', 'Przelew' => true]);
});

it('registers payments, sends to KSeF and reads the limit', function (): void {
    Http::fake([
        IFIRMA . 'faktury/wplaty/prz_faktura_kraj/12_2026.json' => Http::response(['response' => ['Kod' => 0]]),
        IFIRMA . 'fakturakraj/ksef/send/1244512.json' => Http::response(['response' => ['Kod' => 0]]),
        IFIRMA . 'abonent/limit.json' => Http::response(['response' => ['Kod' => 0, 'LimitWykorzystany' => 12, 'LimitPrzyznany' => 1000]]),
    ]);

    IFirma::registerPayment('12/2026', 246.0, date: new DateTimeImmutable('2026-11-05'));
    IFirma::sendToKsef('1244512');

    expect(IFirma::limit())->toBe(['used' => 12, 'granted' => 1000]);

    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'wplaty') && $request->body() === '{"Kwota":246.0,"Data":"2026-11-05"}');
    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'ksef/send') && $request->body() === '{"DataWysylki":null}');
    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'abonent/limit.json')
        && $request->hasHeader('Authentication', Signature::header('jan', Signature::hmac(IFIRMA . 'abonent/limit.json', 'jan', 'abonent', '', '0102030405060708'))));
});

it('maps error codes', function (): void {
    config()->set('ifirma.retry.attempts', 1);
    Http::fake(['*' => Http::sequence()
        ->push(['response' => ['Kod' => 201, 'Informacja' => 'Pole NIP jest niepoprawne']])
        ->push(['response' => ['Kod' => 403, 'Informacja' => 'Nieprawidłowy hash']], 401)
        ->push('<html>', 502),
    ]);

    expect(fn() => IFirma::invoice('1'))->toThrow(fn(ApiException $e) => expect($e->isValidationError())->toBeTrue()->and($e->getMessage())->toBe('iFirma error 201: Pole NIP jest niepoprawne'))
        ->and(fn() => IFirma::invoice('1'))->toThrow(fn(ApiException $e) => expect($e->isAuthenticationError())->toBeTrue())
        ->and(fn() => IFirma::invoice('1'))->toThrow(ApiException::class, 'unexpected response');
});

it('wraps connection errors and requires keys', function (): void {
    Http::fake(fn() => throw new ConnectionException('timeout'));
    expect(fn() => IFirma::invoice('1'))->toThrow(ApiException::class, 'Could not connect to iFirma')
        ->and(fn() => IFirma::createBill(['x' => 1]))->toThrow(InvalidConfiguration::class, 'rachunek')
        ->and(fn() => IFirmaConfig::fromArray([]))->toThrow(InvalidConfiguration::class, 'IFIRMA_LOGIN');
});

it('validates invoice input', function (): void {
    $contractor = new Contractor('A', '00-001', 'W');

    expect(fn() => new InvoiceRequest($contractor, [], new DateTimeImmutable()))->toThrow(InvalidArgumentException::class)
        ->and(fn() => new InvoiceRequest($contractor, [new Position('x', 1)], new DateTimeImmutable(), paymentMethod: 'XYZ'))->toThrow(InvalidArgumentException::class)
        ->and(fn() => new Position('x', 1, vatRate: 0.19))->toThrow(InvalidArgumentException::class)
        ->and(fn() => new Position('x', 1, 0))->toThrow(InvalidArgumentException::class);
});
