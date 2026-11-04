<?php

declare(strict_types=1);

namespace Beziworld\IFirma\Exceptions;

use Throwable;

/**
 * Raised when iFirma answers with a code other than 0 or cannot be reached.
 *
 * Codes: 100 technical problem, 101-102 encoding or content type, 200-202
 * structure, validation or account settings, 400-403 authentication,
 * 499 terms not accepted, 500 missing permission.
 */
final class ApiException extends IFirmaException
{
    public function __construct(
        string $message,
        private readonly ?int $iFirmaCode = null,
        private readonly ?int $httpStatus = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $iFirmaCode ?? 0, $previous);
    }

    public static function fromCode(int $code, ?string $information, int $httpStatus): self
    {
        return new self(sprintf('iFirma error %d: %s', $code, $information ?? 'request rejected'), $code, $httpStatus);
    }

    public static function unexpectedResponse(int $httpStatus): self
    {
        return new self(sprintf('iFirma returned an unexpected response (HTTP %d).', $httpStatus), httpStatus: $httpStatus);
    }

    public static function transport(Throwable $previous): self
    {
        return new self('Could not connect to iFirma: ' . $previous->getMessage(), previous: $previous);
    }

    /**
     * The iFirma response code ("Kod").
     */
    public function iFirmaCode(): ?int
    {
        return $this->iFirmaCode;
    }

    public function httpStatus(): ?int
    {
        return $this->httpStatus;
    }

    public function isAuthenticationError(): bool
    {
        return $this->iFirmaCode !== null && $this->iFirmaCode >= 400 && $this->iFirmaCode <= 403;
    }

    public function isValidationError(): bool
    {
        return $this->iFirmaCode === 201;
    }
}
