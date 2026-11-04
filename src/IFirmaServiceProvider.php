<?php

declare(strict_types=1);

namespace Beziworld\IFirma;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the iFirma client.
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

        $this->app->singleton(IFirmaClient::class, static fn(Application $app): IFirmaClient => new IFirmaClient(
            $app->make(HttpFactory::class),
            $app->make(IFirmaConfig::class),
        ));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/ifirma.php' => $this->app->configPath('ifirma.php')], 'ifirma-config');
        }
    }
}
