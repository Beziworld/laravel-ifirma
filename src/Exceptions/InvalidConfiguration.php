<?php

declare(strict_types=1);

namespace Beziworld\IFirma\Exceptions;

/**
 * Raised when the package configuration is incomplete.
 */
final class InvalidConfiguration extends IFirmaException
{
    public static function missing(string $key, string $env): self
    {
        return new self(sprintf('iFirma "%s" is not configured. Set %s in the environment.', $key, $env));
    }

    public static function missingKey(string $name): self
    {
        return new self(sprintf('The iFirma API key "%s" is not configured (ifirma.keys.%s).', $name, $name));
    }
}
