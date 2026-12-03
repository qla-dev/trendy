<?php

namespace App\Console\Commands;

use App\Services\Alkus\PantheonInvoices;
use Exception;
use Illuminate\Console\Command;

class CheckAlkusDatabaseCommand extends Command
{
    protected $signature = 'alkus:check-db';

    protected $description = 'Show the SQL Server database used by Alkus Pantheon';

    public function handle(PantheonInvoices $invoices): int
    {
        try {
            $result = $invoices->db()->selectOne('SELECT DB_NAME() AS database_name');
        } catch (Exception $exception) {
            $this->error('Could not connect to Alkus Pantheon or query its database name.');

            return self::FAILURE;
        }

        $this->line($result->database_name);

        return self::SUCCESS;
    }
}
