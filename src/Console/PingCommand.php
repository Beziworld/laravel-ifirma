<?php

declare(strict_types=1);

namespace Beziworld\IFirma\Console;

use Beziworld\IFirma\Exceptions\IFirmaException;
use Beziworld\IFirma\IFirmaClient;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Verifies the credentials with a read-only request.
 *
 * The API usage limit is read when the "abonent" key is configured; otherwise
 * the invoice list of the current day is requested with the "faktura" key.
 */
final class PingCommand extends Command
{
    /** @var string */
    protected $signature = 'ifirma:ping';

    /** @var string */
    protected $description = 'Check the iFirma credentials and connection with a read-only request';

    public function handle(): int
    {
        try {
            $client = $this->laravel->make(IFirmaClient::class);

            if ($client->config()->hasKey('abonent')) {
                $limit = $client->limit();
                $message = sprintf('Connected to iFirma: %d of %d API requests used.', $limit['used'], $limit['granted']);
            } else {
                $client->invoices(CarbonImmutable::today(), perPage: 1);
                $message = 'Connected to iFirma: the invoice list is available.';
            }
        } catch (IFirmaException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info($message);

        return self::SUCCESS;
    }
}
