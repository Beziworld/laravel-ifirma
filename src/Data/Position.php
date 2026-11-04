<?php

declare(strict_types=1);

namespace Beziworld\IFirma\Data;

use InvalidArgumentException;

/**
 * Invoice line ("Pozycja").
 *
 * The unit price is net or gross according to LiczOd of the invoice. The
 * VAT rate is a fraction (0.23, 0.08, 0.05, 0.00) or null for VAT-exempt
 * lines, which use the "ZW" rate type.
 */
final readonly class Position
{
    /**
     * @param string|null $gtu GTU code "01".."13" or null.
     */
    public function __construct(
        public string $name,
        public float $unitPrice,
        public float $quantity = 1,
        public ?float $vatRate = 0.23,
        public string $unit = 'szt.',
        public ?string $gtu = null,
        public ?float $discountPercent = null,
    ) {
        if ($quantity <= 0) {
            throw new InvalidArgumentException('Quantity must be positive.');
        }

        if ($vatRate !== null && ! in_array($vatRate, [0.23, 0.08, 0.05, 0.0], true)) {
            throw new InvalidArgumentException('VAT rate must be 0.23, 0.08, 0.05, 0.00 or null (exempt).');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'StawkaVat' => $this->vatRate,
            'Ilosc' => $this->quantity,
            'CenaJednostkowa' => round($this->unitPrice, 2),
            'NazwaPelna' => mb_substr($this->name, 0, 300),
            'Jednostka' => mb_substr($this->unit, 0, 10),
            'TypStawkiVat' => $this->vatRate === null ? 'ZW' : 'PRC',
            'GTU' => $this->gtu,
            'Rabat' => $this->discountPercent,
        ], static fn(mixed $value): bool => $value !== null) + ['StawkaVat' => $this->vatRate];
    }
}
