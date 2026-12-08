<?php

declare(strict_types=1);

namespace Beziworld\IFirma\Facades;

use Beziworld\IFirma\IFirmaClient;
use Beziworld\IFirma\Testing\IFirmaFake;
use Closure;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Facade;

/**
 * @method static string createInvoice(\Beziworld\IFirma\Data\InvoiceRequest $request)
 * @method static array<array-key, mixed> invoice(string $id, string $kind = 'fakturakraj')
 * @method static string pdf(string $id, bool $duplicate = false, string $kind = 'fakturakraj')
 * @method static list<array<array-key, mixed>> invoices(\DateTimeInterface $from, ?\DateTimeInterface $to = null, array<string, scalar> $filters = [], int $page = 1, int $perPage = 20)
 * @method static \Beziworld\IFirma\Data\KsefState ksefState(string $id, string $kind = 'fakturakraj')
 * @method static string createCorrection(string $invoice, \Beziworld\IFirma\Data\CorrectionRequest $request)
 * @method static array<array-key, mixed> correction(string $id)
 * @method static string correctionPdf(string $id, bool $duplicate = false)
 * @method static string createProforma(\Beziworld\IFirma\Data\ProformaRequest $request)
 * @method static array<array-key, mixed> proforma(string $id)
 * @method static string proformaPdf(string $id, bool $duplicate = false)
 * @method static list<array<array-key, mixed>> proformas(\DateTimeInterface $from, ?\DateTimeInterface $to = null, array<string, scalar> $filters = [], int $page = 1, int $perPage = 20)
 * @method static string|null createInvoiceFromProforma(string $proforma)
 * @method static array<array-key, mixed> findByOrderNumber(string $orderNumber)
 * @method static void sendByEmail(string $id, ?string $email = null, ?string $text = null, string $kind = 'fakturakraj')
 * @method static void registerPayment(string $invoice, float $amount, string $type = 'prz_faktura_kraj', ?\DateTimeInterface $date = null)
 * @method static void sendToKsef(string $id, string $kind = 'fakturakraj')
 * @method static string createBill(array<string, mixed> $bill)
 * @method static array{used: int, granted: int} limit()
 * @method static array<array-key, mixed> call(string $method, string $path, string $keyName, ?array<string, mixed> $body = null, ?bool $retry = null)
 * @method static \Beziworld\IFirma\IFirmaConfig config()
 *
 * @see IFirmaClient
 */
final class IFirma extends Facade
{
    /**
     * Replaces iFirma HTTP responses with canned ones for the current test.
     *
     * @param array<string, mixed> $responses Overrides keyed by a resource pattern, see IFirmaFake::fake().
     */
    public static function fake(array $responses = []): IFirmaFake
    {
        /** @var array<string, array<array-key, mixed>|\GuzzleHttp\Promise\PromiseInterface|\Illuminate\Http\Client\Response|(Closure(\Illuminate\Http\Client\Request): mixed)> $responses */
        return self::testDouble()->fake($responses);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertSent(?Closure $callback = null): void
    {
        self::testDouble()->assertSent($callback);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertNotSent(?Closure $callback = null): void
    {
        self::testDouble()->assertNotSent($callback);
    }

    public static function assertSentCount(int $count): void
    {
        self::testDouble()->assertSentCount($count);
    }

    public static function assertNothingSent(): void
    {
        self::testDouble()->assertNothingSent();
    }

    /**
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public static function assertInvoiceCreated(?Closure $callback = null): void
    {
        self::testDouble()->assertInvoiceCreated($callback);
    }

    /**
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public static function assertCorrectionCreated(?string $invoice = null, ?Closure $callback = null): void
    {
        self::testDouble()->assertCorrectionCreated($invoice, $callback);
    }

    public static function assertSentToKsef(string $id, string $kind = 'fakturakraj'): void
    {
        self::testDouble()->assertSentToKsef($id, $kind);
    }

    protected static function getFacadeAccessor(): string
    {
        return IFirmaClient::class;
    }

    private static function testDouble(): IFirmaFake
    {
        return new IFirmaFake(static::getFacadeApplication()?->make(HttpFactory::class) ?? new HttpFactory());
    }
}
