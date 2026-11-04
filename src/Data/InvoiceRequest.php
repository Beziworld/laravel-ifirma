<?php

declare(strict_types=1);

namespace Beziworld\IFirma\Data;

use DateTimeInterface;
use InvalidArgumentException;

/**
 * Domestic VAT invoice (POST fakturakraj.json).
 */
final readonly class InvoiceRequest
{
    private const array PAYMENT_METHODS = ['GTK', 'POB', 'PRZ', 'KAR', 'PZA', 'CZK', 'KOM', 'BAR', 'DOT', 'PAL', 'ALG', 'P24', 'TPA', 'ELE'];

    /**
     * @param list<Position> $positions
     * @param string $paymentMethod "PRZ" transfer, "GTK" cash, "KAR" card, "POB" cash on delivery, "P24", "TPA", ...
     * @param string $calculateFrom "BRT" (gross prices) or "NET" (net prices).
     * @param array<string, mixed> $attributes Other fields, e.g. ['MiejsceWystawienia' => 'Kraków', 'Uwagi' => '...'].
     */
    public function __construct(
        public Contractor $contractor,
        public array $positions,
        public DateTimeInterface $issueDate,
        public ?DateTimeInterface $saleDate = null,
        public ?DateTimeInterface $paymentDate = null,
        public string $paymentMethod = 'PRZ',
        public string $calculateFrom = 'BRT',
        public float $paid = 0.0,
        public ?string $bankAccount = null,
        public bool $splitPayment = false,
        public ?string $series = null,
        public ?string $template = null,
        public ?int $number = null,
        public array $attributes = [],
    ) {
        if ($positions === []) {
            throw new InvalidArgumentException('An invoice needs at least one position.');
        }

        if (! in_array($paymentMethod, self::PAYMENT_METHODS, true)) {
            throw new InvalidArgumentException(sprintf('Unsupported iFirma payment method "%s".', $paymentMethod));
        }

        if (! in_array($calculateFrom, ['BRT', 'NET'], true)) {
            throw new InvalidArgumentException('Calculation basis must be "BRT" or "NET".');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $invoice = [
            'Zaplacono' => $this->paid,
            'ZaplaconoNaDokumencie' => $this->paid,
            'LiczOd' => $this->calculateFrom,
            'DataWystawienia' => $this->issueDate->format('Y-m-d'),
            'DataSprzedazy' => ($this->saleDate ?? $this->issueDate)->format('Y-m-d'),
            'FormatDatySprzedazy' => 'DZN',
            'SposobZaplaty' => $this->paymentMethod,
            'RodzajPodpisuOdbiorcy' => 'BPO',
            'WidocznyNumerGios' => false,
            'Numer' => $this->number,
            'SplitPayment' => $this->splitPayment,
            'Pozycje' => array_map(static fn(Position $position): array => $position->toArray(), $this->positions),
            'Kontrahent' => $this->contractor->toArray(),
        ];

        $optional = array_filter([
            'TerminPlatnosci' => $this->paymentDate?->format('Y-m-d'),
            'NumerKontaBankowego' => $this->bankAccount,
            'NazwaSeriiNumeracji' => $this->series,
            'NazwaSzablonu' => $this->template,
        ], static fn(?string $value): bool => $value !== null);

        return $invoice + $optional + $this->attributes;
    }
}
