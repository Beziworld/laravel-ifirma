<?php

declare(strict_types=1);

namespace Beziworld\IFirma\Data;

use DateTimeInterface;
use InvalidArgumentException;

/**
 * Correction of a domestic VAT invoice (POST fakturakraj/korekta/{invoice}.json).
 */
final readonly class CorrectionRequest
{
    public const array REASONS = ['OBOW_RABAT', 'ZWR_SPRZ_TOW', 'ZWR_NAB_KWOT', 'ZWR_NAB_ZAL', 'PODW_CENY', 'POMYLKI'];

    private const array PAYMENT_METHODS = ['GTK', 'POB', 'PRZ', 'KAR', 'PZA', 'CZK', 'KOM', 'BAR', 'DOT', 'PAL', 'ALG', 'P24', 'TPA', 'ELE'];

    /**
     * @param string $reason "OBOW_RABAT" discount, "ZWR_SPRZ_TOW" returned goods, "ZWR_NAB_KWOT" refund of amounts
     *                       not due, "ZWR_NAB_ZAL" refund of advances, "PODW_CENY" price increase, "POMYLKI" errors.
     * @param list<CorrectionPosition> $positions All lines of the corrected invoice after the correction.
     * @param bool $conditionsMet Whether the conditions of the correction were met on the issue date.
     * @param array<string, mixed> $attributes Other fields, e.g. ['MiejsceWystawienia' => 'Kraków', 'Uwagi' => '...'].
     */
    public function __construct(
        public string $reason,
        public array $positions,
        public DateTimeInterface $issueDate,
        public bool $conditionsMet = true,
        public ?DateTimeInterface $paymentDate = null,
        public string $paymentMethod = 'PRZ',
        public float $paid = 0.0,
        public ?string $bankAccount = null,
        public bool $reasonOnPrintout = true,
        public ?string $series = null,
        public array $attributes = [],
    ) {
        if (! in_array($reason, self::REASONS, true)) {
            throw new InvalidArgumentException(sprintf('Unsupported correction reason "%s".', $reason));
        }

        if ($positions === []) {
            throw new InvalidArgumentException('A correction needs at least one position.');
        }

        if (! in_array($paymentMethod, self::PAYMENT_METHODS, true)) {
            throw new InvalidArgumentException(sprintf('Unsupported iFirma payment method "%s".', $paymentMethod));
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $correction = [
            'PowodKorekty' => $this->reason,
            'PowodKorektyNaWydruku' => $this->reasonOnPrintout,
            'SpelnionoWarunki' => $this->conditionsMet,
            'DataWystawienia' => $this->issueDate->format('Y-m-d'),
            'Zaplacono' => $this->paid,
            'SposobZaplaty' => $this->paymentMethod,
            'RodzajPodpisuOdbiorcy' => 'BPO',
            'Pozycje' => array_map(static fn(CorrectionPosition $position): array => $position->toArray(), $this->positions),
        ];

        $optional = array_filter([
            'TerminPlatnosci' => $this->paymentDate?->format('Y-m-d'),
            'NumerKontaBankowego' => $this->bankAccount,
            'NazwaSeriiNumeracji' => $this->series,
        ], static fn(?string $value): bool => $value !== null);

        return $correction + $optional + $this->attributes;
    }
}
