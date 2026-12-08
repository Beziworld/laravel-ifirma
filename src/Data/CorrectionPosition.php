<?php

declare(strict_types=1);

namespace Beziworld\IFirma\Data;

use InvalidArgumentException;

/**
 * Line of a correction invoice.
 *
 * It describes the line after the correction. A correction lists at least as
 * many lines as the corrected invoice; a line that no longer applies, such as
 * returned goods, is kept with a quantity of zero.
 */
final readonly class CorrectionPosition
{
    /**
     * @param float|null $vatRate Fraction (0.23, 0.08, 0.05, 0.00) or null for VAT-exempt lines.
     * @param string|null $gtu GTU code "01".."13" or null.
     */
    public function __construct(
        public string $name,
        public float $unitPrice,
        public float $quantity,
        public ?float $vatRate = 0.23,
        public string $unit = 'szt.',
        public ?string $gtu = null,
    ) {
        if ($quantity < 0) {
            throw new InvalidArgumentException('Quantity of a corrected line cannot be negative.');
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
            'Ilosc' => $this->quantity,
            'CenaJednostkowa' => round($this->unitPrice, 2),
            'NazwaPelna' => mb_substr($this->name, 0, 300),
            'Jednostka' => mb_substr($this->unit, 0, 10),
            'TypStawkiVat' => $this->vatRate === null ? 'ZW' : 'PRC',
            'GTU' => $this->gtu,
        ], static fn(mixed $value): bool => $value !== null) + ['StawkaVat' => $this->vatRate];
    }
}
