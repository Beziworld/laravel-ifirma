<?php

declare(strict_types=1);

namespace Beziworld\IFirma;

use Beziworld\IFirma\Exceptions\InvalidConfiguration;
use Beziworld\IFirma\Support\RetryPolicy;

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
        public int $retryAttempts = 3,
        public int $retrySleep = 200,
        public ?string $logChannel = null,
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
            retryAttempts: self::positiveInt(data_get($config, 'retry.attempts'), 3),
            retrySleep: self::positiveInt(data_get($config, 'retry.sleep'), 200),
            logChannel: is_string($channel = data_get($config, 'log.channel')) && trim($channel) !== '' ? trim($channel) : null,
        );
    }

    public function key(string $name): string
    {
        return $this->keys[$name] ?? throw InvalidConfiguration::missingKey($name);
    }

    public function hasKey(string $name): bool
    {
        return isset($this->keys[$name]);
    }

    public function retryPolicy(): RetryPolicy
    {
        return new RetryPolicy($this->retryAttempts, $this->retrySleep);
    }

    private static function positiveInt(mixed $value, int $default): int
    {
        return is_numeric($value) && (int) $value >= 1 ? (int) $value : $default;
    }
}
