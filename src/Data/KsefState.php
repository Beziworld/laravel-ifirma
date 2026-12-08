<?php

declare(strict_types=1);

namespace Beziworld\IFirma\Data;

/**
 * KSeF submission state of an invoice as reported by iFirma.
 */
final readonly class KsefState
{
    public function __construct(
        public ?string $status,
        public ?string $number,
    ) {}

    /**
     * @param array<array-key, mixed> $invoice Invoice data with the "KsefStatus" and "KsefNumer" fields.
     */
    public static function fromArray(array $invoice): self
    {
        $string = static fn(string $key): ?string => is_scalar($invoice[$key] ?? null) && trim((string) $invoice[$key]) !== '' ? trim((string) $invoice[$key]) : null;

        return new self($string('KsefStatus'), $string('KsefNumer'));
    }

    /**
     * The invoice was accepted by KSeF and has a KSeF number.
     */
    public function isAccepted(): bool
    {
        return $this->status === 'PRZYJETA' && $this->number !== null;
    }

    public function isSubmitted(): bool
    {
        return $this->status !== null || $this->number !== null;
    }
}
