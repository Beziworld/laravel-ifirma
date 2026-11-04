<?php

declare(strict_types=1);

namespace Beziworld\IFirma\Data;

/**
 * Buyer of an invoice ("Kontrahent").
 */
final readonly class Contractor
{
    public function __construct(
        public string $name,
        public string $postCode,
        public string $city,
        public ?string $nip = null,
        public ?string $street = null,
        public ?string $country = null,
        public ?string $email = null,
        public ?string $phone = null,
        public bool $naturalPerson = false,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'Nazwa' => mb_substr($this->name, 0, 150),
            'NIP' => $this->nip !== null ? preg_replace('/[^\dA-Z]/i', '', $this->nip) : null,
            'Ulica' => $this->street,
            'KodPocztowy' => $this->postCode,
            'Miejscowosc' => $this->city,
            'Kraj' => $this->country,
            'Email' => $this->email,
            'Telefon' => $this->phone,
            'OsobaFizyczna' => $this->naturalPerson,
        ], static fn(mixed $value): bool => $value !== null);
    }
}
