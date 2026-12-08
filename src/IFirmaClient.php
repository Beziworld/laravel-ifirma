<?php

declare(strict_types=1);

namespace Beziworld\IFirma;

use Beziworld\IFirma\Data\CorrectionRequest;
use Beziworld\IFirma\Data\InvoiceRequest;
use Beziworld\IFirma\Data\KsefState;
use Beziworld\IFirma\Data\ProformaRequest;
use Beziworld\IFirma\Exceptions\ApiException;
use Beziworld\IFirma\Support\HttpLogger;
use Beziworld\IFirma\Support\Signature;
use DateTimeInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;
use Psr\Log\LoggerInterface;

/**
 * Client of the iFirma API.
 *
 * Every request is signed with HMAC-SHA1 using the API key that authorises
 * the resource ("faktura", "rachunek", "abonent").
 */
class IFirmaClient
{
    public function __construct(
        private readonly HttpFactory $http,
        private readonly IFirmaConfig $config,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    public function config(): IFirmaConfig
    {
        return $this->config;
    }

    /**
     * Issues a domestic VAT invoice and returns its identifier.
     */
    public function createInvoice(InvoiceRequest $request): string
    {
        return $this->identifier($this->call('POST', 'fakturakraj.json', 'faktura', $request->toArray()));
    }

    /**
     * Invoice data; the identifier may also be the invoice number ("12/2026").
     *
     * @param string $kind Document resource, e.g. "fakturakraj", "fakturakraj/korekta", "fakturaproformakraj".
     * @return array<array-key, mixed>
     */
    public function invoice(string $id, string $kind = 'fakturakraj'): array
    {
        $payload = $this->call('GET', $kind . '/' . self::id($id) . '.json', 'faktura');
        $response = is_array($payload['response'] ?? null) ? $payload['response'] : $payload;

        return $response;
    }

    /**
     * @param string $kind Document resource, e.g. "fakturakraj", "fakturakraj/korekta", "fakturaproformakraj".
     */
    public function pdf(string $id, bool $duplicate = false, string $kind = 'fakturakraj'): string
    {
        return $this->send('GET', $kind . '/' . self::id($id) . '.pdf' . ($duplicate ? '?typ=dup' : ''), 'faktura', null, 'application/pdf', retry: true)->body();
    }

    /**
     * Invoices issued in the period.
     *
     * @param array<string, scalar> $filters e.g. ['status' => 'nieoplacone', 'nipKontrahenta' => '5261040828', 'typ' => 'prz_faktura_kraj'].
     * @return list<array<array-key, mixed>>
     */
    public function invoices(DateTimeInterface $from, ?DateTimeInterface $to = null, array $filters = [], int $page = 1, int $perPage = 20): array
    {
        return $this->list('faktury.json', $from, $to, $filters, $page, $perPage);
    }

    /**
     * KSeF status and number of an invoice, read from the invoice data.
     *
     * @param string $kind Document resource, "fakturakraj/korekta" for corrections.
     */
    public function ksefState(string $id, string $kind = 'fakturakraj'): KsefState
    {
        return KsefState::fromArray($this->invoice($id, $kind));
    }

    /**
     * Issues a correction of a domestic VAT invoice and returns its identifier.
     *
     * @param string $invoice Identifier or number ("12/2026") of the corrected invoice.
     */
    public function createCorrection(string $invoice, CorrectionRequest $request): string
    {
        return $this->identifier($this->call('POST', 'fakturakraj/korekta/' . self::id($invoice) . '.json', 'faktura', $request->toArray()));
    }

    /**
     * @return array<array-key, mixed>
     */
    public function correction(string $id): array
    {
        return $this->invoice($id, 'fakturakraj/korekta');
    }

    public function correctionPdf(string $id, bool $duplicate = false): string
    {
        return $this->pdf($id, $duplicate, 'fakturakraj/korekta');
    }

    /**
     * Issues a domestic proforma invoice and returns its identifier.
     */
    public function createProforma(ProformaRequest $request): string
    {
        return $this->identifier($this->call('POST', 'fakturaproformakraj.json', 'faktura', $request->toArray()));
    }

    /**
     * @return array<array-key, mixed>
     */
    public function proforma(string $id): array
    {
        return $this->invoice($id, 'fakturaproformakraj');
    }

    public function proformaPdf(string $id, bool $duplicate = false): string
    {
        return $this->pdf($id, $duplicate, 'fakturaproformakraj');
    }

    /**
     * Proforma invoices issued in the period; the filters are the same as for invoices().
     *
     * @param array<string, scalar> $filters
     * @return list<array<array-key, mixed>>
     */
    public function proformas(DateTimeInterface $from, ?DateTimeInterface $to = null, array $filters = [], int $page = 1, int $perPage = 20): array
    {
        return $this->list('proformy.json', $from, $to, $filters, $page, $perPage);
    }

    /**
     * Issues a domestic VAT invoice from the proforma and returns its identifier when iFirma reports one.
     */
    public function createInvoiceFromProforma(string $proforma): ?string
    {
        // A GET request that issues a document, so it is never repeated.
        $identifier = $this->identifier($this->call('GET', 'fakturaproformakraj/add/' . self::id($proforma) . '.json', 'faktura', retry: false));

        return $identifier === '' ? null : $identifier;
    }

    /**
     * Documents (proforma and the invoice issued from it) registered under the order number.
     *
     * @return array<array-key, mixed>
     */
    public function findByOrderNumber(string $orderNumber): array
    {
        $response = $this->call('GET', 'fakturaproformakraj/find/' . self::id($orderNumber) . '.json', 'faktura')['response'] ?? [];

        return is_array($response) ? $response : [];
    }

    /**
     * Sends the document to the e-mail address of the contractor or to the given address.
     *
     * @param string $kind Document resource, e.g. "fakturakraj" or "fakturaproformakraj".
     */
    public function sendByEmail(string $id, ?string $email = null, ?string $text = null, string $kind = 'fakturakraj'): void
    {
        $this->call('POST', $kind . '/send/' . self::id($id) . '.json', 'faktura', array_filter([
            'Tekst' => $text,
            'SkrzynkaEmailOdbiorcy' => $email,
            'Przelew' => true,
        ], static fn(mixed $value): bool => $value !== null));
    }

    /**
     * Registers a payment for an invoice.
     *
     * @param string $type Invoice type code, "prz_faktura_kraj" for domestic VAT invoices.
     */
    public function registerPayment(string $invoice, float $amount, string $type = 'prz_faktura_kraj', ?DateTimeInterface $date = null): void
    {
        $body = ['Kwota' => round($amount, 2)];

        if ($date !== null) {
            $body['Data'] = $date->format('Y-m-d');
        }

        $this->call('POST', sprintf('faktury/wplaty/%s/%s.json', $type, self::id($invoice)), 'faktura', $body);
    }

    /**
     * Sends an invoice to KSeF through iFirma; read the outcome with ksefState().
     *
     * @param string $kind Document resource, e.g. "fakturakraj" or "fakturakraj/korekta" for corrections.
     */
    public function sendToKsef(string $id, string $kind = 'fakturakraj'): void
    {
        $this->call('POST', sprintf('%s/ksef/send/%s.json', $kind, self::id($id)), 'faktura', ['DataWysylki' => null]);
    }

    /**
     * Issues a bill for sales without VAT (rachunekkraj) from a raw payload.
     *
     * @param array<string, mixed> $bill
     */
    public function createBill(array $bill): string
    {
        return $this->identifier($this->call('POST', 'rachunekkraj.json', 'rachunek', $bill));
    }

    /**
     * API usage limit of the subscription.
     *
     * @return array{used: int, granted: int}
     */
    public function limit(): array
    {
        $response = $this->call('GET', 'abonent/limit.json', 'abonent')['response'] ?? [];
        $response = is_array($response) ? $response : [];

        return [
            'used' => is_numeric($response['LimitWykorzystany'] ?? null) ? (int) $response['LimitWykorzystany'] : 0,
            'granted' => is_numeric($response['LimitPrzyznany'] ?? null) ? (int) $response['LimitPrzyznany'] : 0,
        ];
    }

    /**
     * Sends any signed request, e.g. call('POST', 'fakturawdt.json', 'faktura', [...]).
     *
     * Only GET requests are retried by default; pass $retry to override, e.g. false for
     * a GET request with side effects.
     *
     * @param array<string, mixed>|null $body
     * @return array<array-key, mixed>
     */
    public function call(string $method, string $path, string $keyName, ?array $body = null, ?bool $retry = null): array
    {
        $response = $this->send($method, $path, $keyName, $body, retry: $retry ?? strtoupper($method) === 'GET');
        $payload = $response->json();

        if (! is_array($payload)) {
            throw ApiException::unexpectedResponse($response->status());
        }

        $envelope = is_array($payload['response'] ?? null) ? $payload['response'] : [];
        $code = is_numeric($envelope['Kod'] ?? null) ? (int) $envelope['Kod'] : ($response->successful() ? 0 : -1);

        if ($code !== 0 || $response->failed()) {
            throw ApiException::fromCode($code, is_string($envelope['Informacja'] ?? null) ? $envelope['Informacja'] : null, $response->status());
        }

        return $payload;
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function send(string $method, string $path, string $keyName, ?array $body, string $accept = 'application/json', bool $retry = false): Response
    {
        $url = IFirmaConfig::BASE_URL . ltrim($path, '/');
        $content = $body === null ? '' : (string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        $hmac = Signature::hmac($url, $this->config->login, $keyName, $content, $this->config->key($keyName));

        $request = $this->http
            ->createPendingRequest()
            ->withHeaders([
                'Authentication' => Signature::header($this->config->login, $hmac),
                'Accept' => $accept,
            ])
            ->timeout($this->config->timeout)
            ->withUserAgent('beziworld-laravel-ifirma/1.0');

        if ($body !== null) {
            $request->withBody($content, 'application/json; charset=UTF-8');
        }

        if ($this->logger !== null) {
            $request->withMiddleware(HttpLogger::middleware($this->logger, 'iFirma'));
        }

        // Only reads are repeated. iFirma has no idempotency key, so issuing documents, sending e-mails,
        // registering payments and submitting to KSeF run exactly once.
        if ($retry) {
            $request = $this->config->retryPolicy()->apply($request);
        }

        try {
            return $request->send($method, $url);
        } catch (ConnectionException $exception) {
            throw ApiException::transport($exception);
        }
    }

    /**
     * @param array<string, scalar> $filters
     * @return list<array<array-key, mixed>>
     */
    private function list(string $resource, DateTimeInterface $from, ?DateTimeInterface $to, array $filters, int $page, int $perPage): array
    {
        $query = array_filter([
            'dataOd' => $from->format('Y-m-d'),
            'dataDo' => $to?->format('Y-m-d'),
            'strona' => $page,
            'iloscNaStronie' => $perPage,
        ], static fn(mixed $value): bool => $value !== null) + $filters;

        $response = $this->call('GET', $resource . '?' . http_build_query($query), 'faktura')['response'] ?? [];
        $results = is_array($response) && is_array($response['Wynik'] ?? null) ? $response['Wynik'] : [];

        return array_values(array_filter($results, is_array(...)));
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    private function identifier(array $payload): string
    {
        $response = is_array($payload['response'] ?? null) ? $payload['response'] : [];

        return is_scalar($response['Identyfikator'] ?? null) ? (string) $response['Identyfikator'] : '';
    }

    /**
     * Invoice numbers are passed with "/" replaced by "_".
     */
    private static function id(string $id): string
    {
        return rawurlencode(str_replace('/', '_', $id));
    }
}
