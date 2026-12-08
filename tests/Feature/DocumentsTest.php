<?php

declare(strict_types=1);

use Beziworld\IFirma\Data\Contractor;
use Beziworld\IFirma\Data\CorrectionPosition;
use Beziworld\IFirma\Data\CorrectionRequest;
use Beziworld\IFirma\Data\KsefState;
use Beziworld\IFirma\Data\Position;
use Beziworld\IFirma\Data\ProformaRequest;
use Beziworld\IFirma\Facades\IFirma;
use Beziworld\IFirma\Support\Signature;
use Beziworld\IFirma\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('issues a correction of a domestic invoice', function (): void {
    Http::fake([IFIRMA . 'fakturakraj/korekta/12_2026.json' => Http::response(['response' => ['Kod' => 0, 'Identyfikator' => '152212']])]);

    $id = IFirma::createCorrection('12/2026', new CorrectionRequest(
        reason: 'ZWR_SPRZ_TOW',
        positions: [new CorrectionPosition('Neseser', 150.0, 0), new CorrectionPosition('Szkolenie', 50.0, 1, vatRate: null, gtu: '12')],
        issueDate: new DateTimeImmutable('2026-11-20'),
        paymentDate: new DateTimeImmutable('2026-11-27'),
        series: 'KOR',
        attributes: ['Uwagi' => 'Zwrot'],
    ));

    expect($id)->toBe('152212');

    Http::assertSent(function (Request $request): bool {
        $data = $request->data();

        return $request->method() === 'POST'
            && $request->hasHeader('Authentication', Signature::header('jan', Signature::hmac(IFIRMA . 'fakturakraj/korekta/12_2026.json', 'jan', 'faktura', $request->body(), TestCase::INVOICE_KEY)))
            && $data['PowodKorekty'] === 'ZWR_SPRZ_TOW'
            && $data['SpelnionoWarunki'] === true
            && $data['DataWystawienia'] === '2026-11-20'
            && $data['TerminPlatnosci'] === '2026-11-27'
            && $data['NazwaSeriiNumeracji'] === 'KOR'
            && $data['Uwagi'] === 'Zwrot'
            && $data['RodzajPodpisuOdbiorcy'] === 'BPO'
            && $data['Pozycje'][0]['Ilosc'] === 0.0
            && $data['Pozycje'][0]['StawkaVat'] === 0.23
            && $data['Pozycje'][1]['TypStawkiVat'] === 'ZW'
            && $data['Pozycje'][1]['StawkaVat'] === null
            && $data['Pozycje'][1]['GTU'] === '12';
    });
});

it('reads corrections and sends them to KSeF', function (): void {
    Http::fake([
        IFIRMA . 'fakturakraj/korekta/152212.json' => Http::response(['response' => ['Kod' => 0, 'PelnyNumer' => '1/2026/kor', 'KsefStatus' => 'PRZYJETA', 'KsefNumer' => '5261040828-20261120-AB-12']]),
        IFIRMA . 'fakturakraj/korekta/152212.pdf*' => Http::response('%PDF', 200, ['Content-Type' => 'application/pdf']),
        IFIRMA . 'fakturakraj/korekta/ksef/send/152212.json' => Http::response(['response' => ['Kod' => 0]]),
    ]);

    IFirma::sendToKsef('152212', 'fakturakraj/korekta');

    expect(IFirma::correction('152212')['PelnyNumer'])->toBe('1/2026/kor')
        ->and(IFirma::correctionPdf('152212', duplicate: true))->toBe('%PDF')
        ->and(IFirma::ksefState('152212', 'fakturakraj/korekta')->isAccepted())->toBeTrue();

    Http::assertSent(fn(Request $request): bool => str_ends_with($request->url(), 'korekta/152212.pdf?typ=dup'));
});

it('reads the KSeF state of an invoice', function (): void {
    Http::fake([IFIRMA . 'fakturakraj/7.json' => Http::response(['response' => ['Kod' => 0, 'KsefStatus' => 'PRZYJETA', 'KsefNumer' => '5261040828-20261104-6505FF400000-26']])]);

    $state = IFirma::ksefState('7');

    expect($state->status)->toBe('PRZYJETA')
        ->and($state->number)->toBe('5261040828-20261104-6505FF400000-26')
        ->and($state->isAccepted())->toBeTrue()
        ->and($state->isSubmitted())->toBeTrue()
        ->and(KsefState::fromArray(['KsefStatus' => '', 'KsefNumer' => null])->isSubmitted())->toBeFalse();
});

it('issues proformas and converts them to invoices', function (): void {
    Http::fake([
        IFIRMA . 'fakturaproformakraj.json' => Http::response(['response' => ['Kod' => 0, 'Identyfikator' => '3654778']]),
        IFIRMA . 'fakturaproformakraj/add/3654778.json' => Http::response(['response' => ['Kod' => 0, 'Identyfikator' => '1244513']]),
        IFIRMA . 'fakturaproformakraj/find/ZAM_7.json' => Http::response(['response' => ['Kod' => 0, 'Wynik' => [['Typ' => 'PROFORMA']]]]),
        IFIRMA . 'fakturaproformakraj/3654778.json' => Http::response(['response' => ['Kod' => 0, 'PelnyNumer' => '1/2026/PF']]),
        IFIRMA . 'fakturaproformakraj/3654778.pdf' => Http::response('%PDF', 200),
        IFIRMA . 'fakturaproformakraj/send/3654778.json' => Http::response(['response' => ['Kod' => 0]]),
        IFIRMA . 'proformy.json*' => Http::response(['response' => ['Kod' => 0, 'Wynik' => [['FakturaId' => 3654778]]]]),
    ]);

    $id = IFirma::createProforma(new ProformaRequest(
        contractor: new Contractor('Jan Kowalski', '00-001', 'Warszawa', naturalPerson: true),
        positions: [new Position('Usługa', 100.0)],
        issueDate: new DateTimeImmutable('2026-11-04'),
        orderNumber: 'ZAM/7',
        paymentDate: new DateTimeImmutable('2026-11-11'),
        bankAccount: '61109010140000071219812874',
        template: 'Proforma',
    ));

    IFirma::sendByEmail($id, kind: 'fakturaproformakraj');

    expect($id)->toBe('3654778')
        ->and(IFirma::proforma($id)['PelnyNumer'])->toBe('1/2026/PF')
        ->and(IFirma::proformaPdf($id))->toBe('%PDF')
        ->and(IFirma::proformas(new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2026-11-30'))[0]['FakturaId'])->toBe(3654778)
        ->and(IFirma::findByOrderNumber('ZAM/7')['Wynik'][0]['Typ'])->toBe('PROFORMA')
        ->and(IFirma::createInvoiceFromProforma($id))->toBe('1244513');

    Http::assertSent(function (Request $request): bool {
        $data = $request->data();

        return str_ends_with($request->url(), 'fakturaproformakraj.json')
            && $data['TypFakturyKrajowej'] === 'SPRZ'
            && $data['NumerZamowienia'] === 'ZAM/7'
            && $data['Numer'] === null
            && $data['TerminPlatnosci'] === '2026-11-11'
            && $data['NazwaSzablonu'] === 'Proforma'
            && $data['Kontrahent']['OsobaFizyczna'] === true;
    });
    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'proformy.json?dataOd=2026-11-01&dataDo=2026-11-30'));
    Http::assertSent(fn(Request $request): bool => $request->method() === 'GET' && str_ends_with($request->url(), 'add/3654778.json'));
});

it('returns null when the conversion reports no identifier', function (): void {
    Http::fake([IFIRMA . '*' => Http::response(['response' => ['Kod' => 0]])]);

    expect(IFirma::createInvoiceFromProforma('1/2026/PF'))->toBeNull();
});

it('validates correction and proforma input', function (): void {
    $contractor = new Contractor('A', '00-001', 'W');
    $line = new CorrectionPosition('x', 1, 0);

    expect(fn() => new CorrectionRequest('INNY', [$line], new DateTimeImmutable()))->toThrow(InvalidArgumentException::class, 'reason')
        ->and(fn() => new CorrectionRequest('POMYLKI', [], new DateTimeImmutable()))->toThrow(InvalidArgumentException::class)
        ->and(fn() => new CorrectionRequest('POMYLKI', [$line], new DateTimeImmutable(), paymentMethod: 'XYZ'))->toThrow(InvalidArgumentException::class)
        ->and(fn() => new CorrectionPosition('x', 1, -1))->toThrow(InvalidArgumentException::class)
        ->and(fn() => new CorrectionPosition('x', 1, 1, vatRate: 0.19))->toThrow(InvalidArgumentException::class)
        ->and(fn() => new ProformaRequest($contractor, [], new DateTimeImmutable(), 'Z1'))->toThrow(InvalidArgumentException::class)
        ->and(fn() => new ProformaRequest($contractor, [new Position('x', 1)], new DateTimeImmutable(), ''))->toThrow(InvalidArgumentException::class)
        ->and(fn() => new ProformaRequest($contractor, [new Position('x', 1)], new DateTimeImmutable(), 'Z1', paymentMethod: 'XYZ'))->toThrow(InvalidArgumentException::class)
        ->and(fn() => new ProformaRequest($contractor, [new Position('x', 1)], new DateTimeImmutable(), 'Z1', type: 'XYZ'))->toThrow(InvalidArgumentException::class)
        ->and(fn() => new ProformaRequest($contractor, [new Position('x', 1)], new DateTimeImmutable(), 'Z1', calculateFrom: 'XYZ'))->toThrow(InvalidArgumentException::class);
});
