<?php

declare(strict_types=1);

namespace Beziworld\IFirma\Testing;

use Beziworld\IFirma\IFirmaConfig;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Assert as PHPUnit;

/**
 * Test double for applications that use the iFirma client.
 *
 * It works at the HTTP layer: it registers canned iFirma responses on the
 * application's HTTP client factory, so the real client, its HMAC signing and
 * its data objects run unchanged while no request leaves the test. Assertions
 * inspect only the requests sent to the iFirma API host.
 */
final class IFirmaFake
{
    public function __construct(private readonly HttpFactory $http) {}

    /**
     * Registers the canned responses.
     *
     * @param array<string, array<array-key, mixed>|PromiseInterface|Response|(Closure(Request): mixed)> $responses
     *        Overrides keyed by a resource pattern relative to the API root, such as "fakturakraj/*" or
     *        "faktury.json*". An array becomes a JSON response with HTTP 200; overrides take precedence.
     */
    public function fake(array $responses = []): self
    {
        $stubs = [];

        foreach ($responses + self::defaults() as $path => $response) {
            $stubs[IFirmaConfig::BASE_URL . ltrim($path, '/')] = is_array($response) ? HttpFactory::response($response) : $response;
        }

        $this->http->fake($stubs);

        return $this;
    }

    /**
     * Asserts that at least one iFirma request matched the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isNotEmpty(), 'No matching iFirma request was sent.');
    }

    /**
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertNotSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isEmpty(), 'An unexpected iFirma request was sent.');
    }

    public function assertSentCount(int $count): void
    {
        PHPUnit::assertCount($count, $this->recorded(), sprintf('Expected %d iFirma requests, %d were sent.', $count, $this->recorded()->count()));
    }

    public function assertNothingSent(): void
    {
        $this->assertSentCount(0);
    }

    /**
     * Asserts that a domestic VAT invoice was issued, optionally matching the decoded request body.
     *
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public function assertInvoiceCreated(?Closure $callback = null): void
    {
        $this->assertCreated('fakturakraj.json', $callback);
    }

    /**
     * Asserts that a correction of the invoice was issued, optionally matching the decoded request body.
     *
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public function assertCorrectionCreated(?string $invoice = null, ?Closure $callback = null): void
    {
        $this->assertSent(static fn(Request $request): bool => $request->method() === 'POST'
            && preg_match('#/fakturakraj/korekta/([^/]+)\.json$#', self::path($request), $match) === 1
            && ($invoice === null || $match[1] === rawurlencode(str_replace('/', '_', $invoice)))
            && ($callback === null || $callback($request->data())));
    }

    /**
     * Asserts that the invoice was submitted to KSeF.
     *
     * @param string $kind Document resource, "fakturakraj/korekta" for corrections.
     */
    public function assertSentToKsef(string $id, string $kind = 'fakturakraj'): void
    {
        $this->assertSent(static fn(Request $request): bool => $request->method() === 'POST'
            && str_ends_with(self::path($request), '/iapi/' . $kind . '/ksef/send/' . rawurlencode(str_replace('/', '_', $id)) . '.json'));
    }

    /**
     * Requests sent to iFirma, optionally filtered by the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     * @return Collection<int, Request>
     */
    public function recorded(?Closure $callback = null): Collection
    {
        $host = parse_url(IFirmaConfig::BASE_URL, PHP_URL_HOST);

        return $this->http->recorded()
            ->map(static fn(array $pair): Request => $pair[0])
            ->filter(static fn(Request $request): bool => parse_url($request->url(), PHP_URL_HOST) === $host
                && ($callback === null || $callback($request)))
            ->values();
    }

    /**
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    private function assertCreated(string $resource, ?Closure $callback): void
    {
        $this->assertSent(static fn(Request $request): bool => $request->method() === 'POST'
            && str_ends_with(self::path($request), '/iapi/' . $resource)
            && ($callback === null || $callback($request->data())));
    }

    /**
     * Default responses, the more specific patterns first.
     *
     * @return array<string, array<array-key, mixed>|Response|PromiseInterface>
     */
    private static function defaults(): array
    {
        $ok = ['response' => ['Kod' => 0, 'Informacja' => '']];
        $pdf = HttpFactory::response('%PDF-1.4 fake', 200, ['Content-Type' => 'application/pdf']);
        $list = static fn(string $kind, string $number): array => ['response' => ['Kod' => 0, 'Informacja' => '', 'Wynik' => [[
            'KontrahentNazwa' => 'ACME Sp. z o.o.',
            'NIPKontrahenta' => '5261040828',
            'DataWystawienia' => '2026-11-04',
            'PelnyNumer' => $number,
            'Brutto' => 246,
            'FakturaId' => 1244512,
            'Rodzaj' => $kind,
            'Waluta' => 'PLN',
            'Zaplacono' => 0,
            'TerminPlatnosci' => '2026-11-18',
            'CzyWyslano' => false,
            'CzySzkic' => false,
            'KsefNumer' => $kind === 'prz_faktura_kraj' ? '5261040828-20261104-6505FF400000-26' : null,
            'KsefStatus' => $kind === 'prz_faktura_kraj' ? 'PRZYJETA' : null,
        ]]]];

        return [
            '*/ksef/send/*' => $ok,
            '*/send/*' => $ok,
            'faktury/wplaty/*' => $ok,
            '*.pdf*' => $pdf,
            'fakturaproformakraj/add/*' => ['response' => ['Kod' => 0, 'Informacja' => 'Faktura została pomyślnie dodana.', 'Identyfikator' => '1244513']],
            'fakturaproformakraj/find/*' => $ok,
            'fakturakraj/korekta*' => ['response' => [
                'Kod' => 0,
                'Informacja' => 'Faktura korygująca została dodana pomyślnie.',
                'Identyfikator' => '152212',
                'PelnyNumer' => '1/11/2026/kor',
            ]],
            'fakturaproformakraj*' => ['response' => [
                'Kod' => 0,
                'Informacja' => 'Faktura została pomyślnie dodana.',
                'Identyfikator' => '3654778',
                'PelnyNumer' => '1/11/2026/PF',
            ]],
            'faktury.json*' => $list('prz_faktura_kraj', '1/11/2026'),
            'proformy.json*' => $list('proforma', '1/11/2026/PF'),
            'abonent/limit.json' => ['response' => ['Kod' => 0, 'LimitWykorzystany' => 12, 'LimitPrzyznany' => 1000]],
            'fakturakraj*' => ['response' => [
                'Kod' => 0,
                'Informacja' => 'Faktura została pomyślnie dodana.',
                'Identyfikator' => '1244512',
                'PelnyNumer' => '1/11/2026',
                'KsefNumer' => '5261040828-20261104-6505FF400000-26',
                'KsefStatus' => 'PRZYJETA',
            ]],
            '*' => $ok,
        ];
    }

    private static function path(Request $request): string
    {
        $path = parse_url($request->url(), PHP_URL_PATH);

        return is_string($path) ? $path : '';
    }
}
