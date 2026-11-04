<?php

declare(strict_types=1);

namespace Beziworld\IFirma\Support;

/**
 * iFirma request authentication.
 *
 * The HMAC-SHA1 is computed over url (without query string) + login + key
 * name + exact request body, with the hexadecimal API key decoded to bytes.
 */
final class Signature
{
    public static function hmac(string $url, string $login, string $keyName, string $content, #[\SensitiveParameter] string $hexKey): string
    {
        $base = explode('?', $url, 2)[0];

        return hash_hmac('sha1', $base . $login . $keyName . $content, (string) hex2bin($hexKey));
    }

    public static function header(string $login, string $hmac): string
    {
        return sprintf('IAPIS user=%s, hmac-sha1=%s', $login, $hmac);
    }
}
