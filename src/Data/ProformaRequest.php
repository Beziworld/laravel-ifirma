<?php

declare(strict_types=1);

namespace Beziworld\IFirma\Data;

use DateTimeInterface;
use InvalidArgumentException;

/**
 * Domestic proforma invoice (POST fakturaproformakraj.json).
 */
final readonly class ProformaRequest
{
    private const array PAYMENT_METHODS = ['GTK', 'POB', 'PRZ', 'KAR', 'PZA', 'CZK', 'KOM', 'BAR', 'DOT', 'PAL', 'ALG', 'P24', 'TPA', 'ELE'];

    /**
     * @param list<Position> $positions
     * @param string $orderNumber Order number (up to 30 characters), also used to find the proforma later.
     * @param string $type "SPRZ" sale, "BUD" construction, "ZAL" advance.
     * @param string $calculateFrom "BRT" (gross prices) or "NET" (net prices).
     * @param array<string, mixed> $attributes Other fields, e.g. ['MiejsceWystawienia' => 'Kraków', 'Uwagi' => '...'].
     */
    public function __construct(
        public Contractor $contractor,
        public array $positions,
        public DateTimeInterface $issueDate,
        public string $orderNumber,
        public ?DateTimeInterface $paymentDate = null,
        public string $paymentMethod = 'PRZ',
        public string $type = 'SPRZ',
        public string $calculateFrom = 'BRT',
        public ?string $bankAccount = null,
        public ?string $series = null,
        public ?string $template = null,
        public array $attributes = [],
    ) {
        if ($positions === []) {
            throw new InvalidArgumentException('A proforma needs at least one position.');
        }

        if (trim($orderNumber) === '' || mb_strlen($orderNumber) > 30) {
            throw new InvalidArgumentException('The order number must have 1 to 30 characters.');
        }

        if (! in_array($paymentMethod, self::PAYMENT_METHODS, true)) {
            throw new InvalidArgumentException(sprintf('Unsupported iFirma payment method "%s".', $paymentMethod));
        }

        if (! in_array($type, ['SPRZ', 'BUD', 'ZAL'], true)) {
            throw new InvalidArgumentException('Proforma type must be "SPRZ", "BUD" or "ZAL".');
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
        $proforma = [
            'LiczOd' => $this->calculateFrom,
            'TypFakturyKrajowej' => $this->type,
            'DataWystawienia' => $this->issueDate->format('Y-m-d'),
            'SposobZaplaty' => $this->paymentMethod,
            'RodzajPodpisuOdbiorcy' => 'BPO',
            'WidocznyNumerGios' => false,
            'Numer' => null,
            'NumerZamowienia' => $this->orderNumber,
            'Pozycje' => array_map(static fn(Position $position): array => $position->toArray(), $this->positions),
            'Kontrahent' => $this->contractor->toArray(),
        ];

        $optional = array_filter([
            'TerminPlatnosci' => $this->paymentDate?->format('Y-m-d'),
            'NumerKontaBankowego' => $this->bankAccount,
            'NazwaSeriiNumeracji' => $this->series,
            'NazwaSzablonu' => $this->template,
        ], static fn(?string $value): bool => $value !== null);

        return $proforma + $optional + $this->attributes;
    }
}
