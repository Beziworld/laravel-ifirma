<?php

declare(strict_types=1);

namespace Beziworld\IFirma;

use Beziworld\IFirma\Console\PingCommand;
use Composer\InstalledVersions;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

/**
 * Registers the iFirma client, the console command and the "about" section.
 */
final class IFirmaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/ifirma.php', 'ifirma');

        $this->app->singleton(IFirmaConfig::class, static function (Application $app): IFirmaConfig {
            /** @var array<string, mixed> $config */
            $config = $app->make(Config::class)->get('ifirma', []);

            return IFirmaConfig::fromArray($config);
        });

        $this->app->singleton(IFirmaClient::class, static function (Application $app): IFirmaClient {
            $config = $app->make(IFirmaConfig::class);

            $logger = $config->logChannel === null ? null : $app->make('log')->channel($config->logChannel);

            return new IFirmaClient(
                $app->make(HttpFactory::class),
                $config,
                $logger instanceof LoggerInterface ? $logger : null,
            );
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/ifirma.php' => $this->app->configPath('ifirma.php')], 'ifirma-config');
            $this->commands([PingCommand::class]);
            $this->registerAboutSection();
        }
    }

    /**
     * Adds an "iFirma" section to "php artisan about" without revealing any credential.
     */
    private function registerAboutSection(): void
    {
        if (! class_exists(AboutCommand::class)) {
            return;
        }

        AboutCommand::add('iFirma', function (): array {
            $config = $this->app->make(Config::class);
            $configured = static fn(string $key): bool => is_string($value = $config->get($key)) && trim($value) !== '';
            $status = static fn(bool $set): string => $set ? '<fg=green;options=bold>CONFIGURED</>' : '<fg=yellow;options=bold>MISSING</>';

            return [
                'Version' => InstalledVersions::isInstalled('beziworld/laravel-ifirma')
                    ? (string) InstalledVersions::getPrettyVersion('beziworld/laravel-ifirma')
                    : 'unknown',
                'Credentials' => $status($configured('ifirma.login') && $configured('ifirma.keys.faktura')),
                'Bill key' => $status($configured('ifirma.keys.rachunek')),
                'Subscriber key' => $status($configured('ifirma.keys.abonent')),
                'Log channel' => is_string($channel = $config->get('ifirma.log.channel')) && $channel !== '' ? $channel : 'none',
            ];
        });
    }
}
