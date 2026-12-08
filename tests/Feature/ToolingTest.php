<?php

declare(strict_types=1);

use Beziworld\IFirma\Data\Contractor;
use Beziworld\IFirma\Data\CorrectionPosition;
use Beziworld\IFirma\Data\CorrectionRequest;
use Beziworld\IFirma\Data\InvoiceRequest;
use Beziworld\IFirma\Data\Position;
use Beziworld\IFirma\Exceptions\ApiException;
use Beziworld\IFirma\Facades\IFirma;
use Beziworld\IFirma\IFirmaClient;
use Beziworld\IFirma\Support\HttpLogger;
use Beziworld\IFirma\Support\RetryPolicy;
use Beziworld\IFirma\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\AssertionFailedError;

beforeEach(function (): void {
    config()->set('ifirma.retry.sleep', 1);
});

function ifirmaInvoiceRequest(): InvoiceRequest
{
    return new InvoiceRequest(
        contractor: new Contractor('ACME Sp. z o.o.', '00-001', 'Warszawa', nip: '5261040828'),
        positions: [new Position('Usługa', 123.0)],
        issueDate: new DateTimeImmutable('2026-11-04'),
    );
}

it('retries transient failures of reads with the same signature', function (): void {
    Http::fake([IFIRMA . 'fakturakraj/12_2026.json' => Http::sequence()
        ->push('<html>', 503)
        ->push(['response' => ['Kod' => 0, 'PelnyNumer' => '12/2026']])]);

    expect(IFirma::invoice('12/2026')['PelnyNumer'])->toBe('12/2026');

    $signatures = Http::recorded()->map(fn(array $pair): string => $pair[0]->header('Authentication')[0]);

    expect($signatures)->toHaveCount(2)->and($signatures->unique())->toHaveCount(1);
});

it('retries PDF downloads and lists', function (): void {
    Http::fake([
        IFIRMA . '*.pdf*' => Http::sequence()->push('', 502)->push('%PDF', 200),
        IFIRMA . 'faktury.json*' => Http::sequence()->push('', 500)->push(['response' => ['Kod' => 0, 'Wynik' => []]]),
    ]);

    expect(IFirma::pdf('1'))->toBe('%PDF')
        ->and(IFirma::invoices(new DateTimeImmutable('2026-11-01')))->toBe([]);

    Http::assertSentCount(4);
});

it('never retries issuing invoices, e-mails, KSeF submissions or proforma conversion', function (): void {
    Http::fake([IFIRMA . '*' => Http::response('<html>', 503)]);

    expect(fn() => IFirma::createInvoice(ifirmaInvoiceRequest()))->toThrow(ApiException::class)
        ->and(fn() => IFirma::createCorrection('1', new CorrectionRequest('POMYLKI', [new CorrectionPosition('x', 1, 1)], new DateTimeImmutable())))->toThrow(ApiException::class)
        ->and(fn() => IFirma::sendByEmail('1'))->toThrow(ApiException::class)
        ->and(fn() => IFirma::sendToKsef('1'))->toThrow(ApiException::class)
        ->and(fn() => IFirma::registerPayment('1', 10.0))->toThrow(ApiException::class)
        ->and(fn() => IFirma::createInvoiceFromProforma('1'))->toThrow(ApiException::class);

    Http::assertSentCount(6);
});

it('does not retry client errors', function (): void {
    Http::fake([IFIRMA . '*' => Http::response(['response' => ['Kod' => 403, 'Informacja' => 'Nieprawidłowy hash']], 401)]);

    expect(fn() => IFirma::invoice('1'))->toThrow(ApiException::class, 'iFirma error 403');

    Http::assertSentCount(1);
});

it('gives up after the configured attempts', function (): void {
    config()->set('ifirma.retry.attempts', 2);
    Http::fake([IFIRMA . '*' => Http::response('<html>', 502)]);

    expect(fn() => IFirma::invoice('1'))->toThrow(ApiException::class, 'HTTP 502');

    Http::assertSentCount(2);
});

it('can disable retrying', function (): void {
    config()->set('ifirma.retry.attempts', 1);
    Http::fake([IFIRMA . '*' => Http::response('<html>', 500)]);

    expect(fn() => IFirma::invoice('1'))->toThrow(ApiException::class);

    Http::assertSentCount(1);
});

it('retries connection errors and wraps the last one', function (): void {
    Http::fake([IFIRMA . '*' => fn() => throw new ConnectionException('timed out')]);

    expect(fn() => IFirma::invoice('1'))->toThrow(ApiException::class, 'Could not connect to iFirma');
});

it('classifies transient failures', function (): void {
    expect(RetryPolicy::isTransient(new ConnectionException('x')))->toBeTrue()
        ->and(RetryPolicy::isTransient(new RuntimeException('x')))->toBeFalse();
});

it('logs requests to the configured channel without credentials', function (): void {
    config()->set('ifirma.log.channel', 'ifirma-test');
    $logger = Mockery::mock(Psr\Log\LoggerInterface::class);
    $logger->shouldReceive('log')->once()->withArgs(fn(string $level, string $message, array $context): bool => $level === 'info'
        && $message === 'iFirma API request'
        && $context['method'] === 'GET'
        && $context['url'] === IFIRMA . 'fakturakraj/12_2026.json'
        && $context['status'] === 200
        && is_int($context['duration_ms'])
        && ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), 'hmac')
        && ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), TestCase::INVOICE_KEY));
    Log::shouldReceive('channel')->with('ifirma-test')->andReturn($logger);
    Http::fake([IFIRMA . '*' => Http::response(['response' => ['Kod' => 0, 'PelnyNumer' => '12/2026']])]);

    app()->forgetInstance(IFirmaClient::class);
    IFirma::clearResolvedInstances();

    expect(IFirma::invoice('12/2026')['PelnyNumer'])->toBe('12/2026');
});

it('masks credential-like query parameters in logged URLs', function (): void {
    expect(HttpLogger::maskedUrl('https://user:pw@www.ifirma.pl/iapi/x.json?klucz=abc&strona=2&apiKey=k&hmac=h'))
        ->toBe('https://www.ifirma.pl/iapi/x.json?klucz=***&strona=2&apiKey=***&hmac=***')
        ->and(HttpLogger::maskedUrl('https://www.ifirma.pl/iapi/x.json'))->toBe('https://www.ifirma.pl/iapi/x.json');
});

it('adds a section to the about command', function (): void {
    config()->set('ifirma.log.channel', 'stack');

    Artisan::call('about', ['--only' => 'ifirma', '--json' => true]);

    $about = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($about['i_firma'])->toMatchArray(['log_channel' => 'stack'])
        ->and($about['i_firma']['credentials'])->toContain('CONFIGURED')
        ->and($about['i_firma']['bill_key'])->toContain('MISSING')
        ->and(json_encode($about, JSON_THROW_ON_ERROR))->not->toContain(TestCase::INVOICE_KEY);
});

it('pings the API with the subscriber key', function (): void {
    IFirma::fake();

    $this->artisan('ifirma:ping')->expectsOutputToContain('12 of 1000 API requests used')->assertSuccessful();

    IFirma::assertSent(fn(Request $request): bool => str_ends_with($request->url(), 'abonent/limit.json'));
});

it('pings the API with the invoice key when no subscriber key is set', function (): void {
    config()->set('ifirma.keys.abonent', null);
    IFirma::fake();

    $this->artisan('ifirma:ping')->expectsOutputToContain('invoice list is available')->assertSuccessful();

    IFirma::assertSent(fn(Request $request): bool => str_contains($request->url(), 'faktury.json'));
});

it('reports a failed ping', function (): void {
    Http::fake([IFIRMA . '*' => Http::response(['response' => ['Kod' => 400, 'Informacja' => 'Nieprawidłowy użytkownik']])]);

    $this->artisan('ifirma:ping')->expectsOutputToContain('iFirma error 400')->assertFailed();
});

it('fakes the whole invoicing flow', function (): void {
    IFirma::fake();

    $id = IFirma::createInvoice(ifirmaInvoiceRequest());
    IFirma::sendToKsef($id);
    IFirma::sendByEmail($id, 'jan@example.com');
    $correction = IFirma::createCorrection($id, new CorrectionRequest('ZWR_SPRZ_TOW', [new CorrectionPosition('Usługa', 123.0, 0)], new DateTimeImmutable('2026-11-20')));
    IFirma::sendToKsef($correction, 'fakturakraj/korekta');

    expect($id)->toBe('1244512')
        ->and($correction)->toBe('152212')
        ->and(IFirma::ksefState($id)->isAccepted())->toBeTrue()
        ->and(IFirma::pdf($id))->toStartWith('%PDF')
        ->and(IFirma::invoices(new DateTimeImmutable('2026-11-01'))[0]['KsefStatus'])->toBe('PRZYJETA')
        ->and(IFirma::createInvoiceFromProforma('3654778'))->toBe('1244513')
        ->and(IFirma::limit())->toBe(['used' => 12, 'granted' => 1000]);

    IFirma::assertInvoiceCreated(fn(array $body): bool => $body['Kontrahent']['NIP'] === '5261040828');
    IFirma::assertCorrectionCreated('1244512', fn(array $body): bool => $body['PowodKorekty'] === 'ZWR_SPRZ_TOW');
    IFirma::assertSentToKsef('1244512');
    IFirma::assertSentToKsef('152212', 'fakturakraj/korekta');
    IFirma::assertSent(fn(Request $request): bool => $request->hasHeader('Authentication'));
    IFirma::assertSentCount(10);
});

it('accepts response overrides', function (): void {
    IFirma::fake(['fakturakraj/*' => ['response' => ['Kod' => 0, 'KsefStatus' => 'ODRZUCONA']]]);

    expect(IFirma::ksefState('1')->status)->toBe('ODRZUCONA')
        ->and(IFirma::ksefState('1')->isAccepted())->toBeFalse();
});

it('fails assertions when nothing matches', function (): void {
    IFirma::fake();
    IFirma::assertNothingSent();
    IFirma::assertNotSent();

    expect(fn() => IFirma::assertInvoiceCreated())->toThrow(AssertionFailedError::class)
        ->and(fn() => IFirma::assertCorrectionCreated())->toThrow(AssertionFailedError::class)
        ->and(fn() => IFirma::assertSentToKsef('1'))->toThrow(AssertionFailedError::class);
});

it('ignores requests to other services in assertions', function (): void {
    IFirma::fake();
    Http::fake(['https://other.test/*' => Http::response([])]);
    Http::get('https://other.test/ping');

    IFirma::assertNothingSent();
});
