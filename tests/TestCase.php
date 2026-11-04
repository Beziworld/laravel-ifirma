<?php

declare(strict_types=1);

namespace Beziworld\IFirma\Tests;

use Beziworld\IFirma\IFirmaServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    public const string INVOICE_KEY = 'EAB0D8ACF3308F3B';

    protected function getPackageProviders($app): array
    {
        return [IFirmaServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('ifirma.login', 'jan');
        $app['config']->set('ifirma.keys.faktura', self::INVOICE_KEY);
        $app['config']->set('ifirma.keys.abonent', '0102030405060708');
    }
}
