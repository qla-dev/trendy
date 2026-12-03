<?php

declare(strict_types=1);

use App\Services\Alkus\PantheonInvoices;
use Illuminate\Contracts\Console\Kernel;

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

try {
    require_once __DIR__ . '/../vendor/autoload.php';
    $app = require __DIR__ . '/../bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    $connection = $app->make(PantheonInvoices::class)->db();
    $database = $connection->selectOne('SELECT DB_NAME() AS database_name')->database_name ?? null;
} catch (Throwable $error) {
    http_response_code(503);
    echo "Could not check the Alkus Pantheon database.\n";
    exit;
}

echo match (strtoupper($database ?? '')) {
    'BA_ALKUSKRESEVO' => "Alkus Pantheon database: production\n",
    'BA_ALKUSKRESEVO_TEST_CLONE' => "Alkus Pantheon database: test clone\n",
    default => "Alkus Pantheon database: unknown\n",
};
