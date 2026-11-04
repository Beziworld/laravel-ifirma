<?php

declare(strict_types=1);

namespace Beziworld\IFirma;

use Beziworld\IFirma\Exceptions\InvalidConfiguration;

/**
 * Validated, immutable view of the "ifirma" configuration file.
 */
final readonly class IFirmaConfig
{
    public const string BASE_URL = 'https://www.ifirma.pl/iapi/';

    /**
     * @param array<string, string> $keys API keys (hexadecimal) by key name.
     */
    public function __construct(
        public string $login,
        #[\SensitiveParameter]
        public array $keys,
        public int $timeout = 30,
    ) {}

    /**
     * @param array<string, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        $login = $config['login'] ?? null;
        $keys = [];

        foreach (is_array($config['keys'] ?? null) ? $config['keys'] : [] as $name => $key) {
            if (is_string($key) && trim($key) !== '') {
                $keys[(string) $name] = trim($key);
            }
        }

        return new self(
            login: is_string($login) && trim($login) !== '' ? trim($login) : throw InvalidConfiguration::missing('login', 'IFIRMA_LOGIN'),
            keys: $keys,
            timeout: is_numeric($config['timeout'] ?? null) && (int) $config['timeout'] > 0 ? (int) $config['timeout'] : 30,
        );
    }

    public function key(string $name): string
    {
        return $this->keys[$name] ?? throw InvalidConfiguration::missingKey($name);
    }
}
