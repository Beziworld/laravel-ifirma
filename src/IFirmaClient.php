<?php

declare(strict_types=1);

namespace Beziworld\IFirma;

use Beziworld\IFirma\Data\InvoiceRequest;
use Beziworld\IFirma\Exceptions\ApiException;
use Beziworld\IFirma\Support\Signature;
use DateTimeInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;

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
     * @return array<array-key, mixed>
     */
    public function invoice(string $id): array
    {
        $payload = $this->call('GET', 'fakturakraj/' . self::id($id) . '.json', 'faktura');
        $response = is_array($payload['response'] ?? null) ? $payload['response'] : $payload;

        return $response;
    }

    public function pdf(string $id, bool $duplicate = false): string
    {
        return $this->send('GET', 'fakturakraj/' . self::id($id) . '.pdf' . ($duplicate ? '?typ=dup' : ''), 'faktura', null, 'application/pdf')->body();
    }

    /**
     * Invoices issued in the period.
     *
     * @param array<string, scalar> $filters e.g. ['status' => 'nieoplacone', 'nipKontrahenta' => '5261040828', 'typ' => 'prz_faktura_kraj'].
     * @return list<array<array-key, mixed>>
     */
    public function invoices(DateTimeInterface $from, ?DateTimeInterface $to = null, array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $query = array_filter([
            'dataOd' => $from->format('Y-m-d'),
            'dataDo' => $to?->format('Y-m-d'),
            'strona' => $page,
            'iloscNaStronie' => $perPage,
        ], static fn(mixed $value): bool => $value !== null) + $filters;

        $response = $this->call('GET', 'faktury.json?' . http_build_query($query), 'faktura')['response'] ?? [];
        $results = is_array($response) && is_array($response['Wynik'] ?? null) ? $response['Wynik'] : [];

        return array_values(array_filter($results, is_array(...)));
    }

    /**
     * Sends the invoice to the e-mail address of the contractor or to the given address.
     */
    public function sendByEmail(string $id, ?string $email = null, ?string $text = null): void
    {
        $this->call('POST', 'fakturakraj/send/' . self::id($id) . '.json', 'faktura', array_filter([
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
     * Sends a domestic invoice to KSeF through iFirma.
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
     * @param array<string, mixed>|null $body
     * @return array<array-key, mixed>
     */
    public function call(string $method, string $path, string $keyName, ?array $body = null): array
    {
        $response = $this->send($method, $path, $keyName, $body);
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
    private function send(string $method, string $path, string $keyName, ?array $body, string $accept = 'application/json'): Response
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

        try {
            return $request->send($method, $url);
        } catch (ConnectionException $exception) {
            throw ApiException::transport($exception);
        }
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
