<?php

declare(strict_types=1);

namespace Beziworld\IFirma\Facades;

use Beziworld\IFirma\IFirmaClient;
use Illuminate\Support\Facades\Facade;

/**
 * @method static string createInvoice(\Beziworld\IFirma\Data\InvoiceRequest $request)
 * @method static array<array-key, mixed> invoice(string $id)
 * @method static string pdf(string $id, bool $duplicate = false)
 * @method static list<array<array-key, mixed>> invoices(\DateTimeInterface $from, ?\DateTimeInterface $to = null, array<string, scalar> $filters = [], int $page = 1, int $perPage = 20)
 * @method static void sendByEmail(string $id, ?string $email = null, ?string $text = null)
 * @method static void registerPayment(string $invoice, float $amount, string $type = 'prz_faktura_kraj', ?\DateTimeInterface $date = null)
 * @method static void sendToKsef(string $id, string $kind = 'fakturakraj')
 * @method static string createBill(array<string, mixed> $bill)
 * @method static array{used: int, granted: int} limit()
 * @method static array<array-key, mixed> call(string $method, string $path, string $keyName, ?array<string, mixed> $body = null)
 * @method static \Beziworld\IFirma\IFirmaConfig config()
 *
 * @see IFirmaClient
 */
final class IFirma extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return IFirmaClient::class;
    }
}
