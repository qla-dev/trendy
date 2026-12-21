<?php

declare(strict_types=1);

// Report failures before environment setup, binary discovery, or deployment.
if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('X-Content-Type-Options: nosniff');
    header('X-Accel-Buffering: no');
}

set_exception_handler(static function (Throwable $error): void {
    echo "\nRedeploy stopped: " . get_class($error) . ': ' . $error->getMessage()
        . "\nLocation: " . basename($error->getFile()) . ':' . $error->getLine() . "\n";
    exit(1);
});

register_shutdown_function(static function (): void {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        echo "\nFatal redeploy error: " . $error['message'] . "\n";
    }
});

ini_set('memory_limit', '512M');
ini_set('output_buffering', '0');
ini_set('zlib.output_compression', '0');

while (ob_get_level() > 0) {
    if (!ob_end_flush()) {
        break;
    }
}
ob_implicit_flush(true);
echo "eNalog redeploy revision 2026-12-21.1\n";
flush();

if (filter_var($_GET['diagnostics'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
    echo 'PHP version: ' . PHP_VERSION . "\n";
    echo 'PHP handler: ' . PHP_SAPI . "\n";
    foreach (['putenv', 'proc_open', 'proc_get_status', 'proc_close', 'escapeshellarg', 'set_time_limit'] as $function) {
        echo $function . ': ' . (function_exists($function) ? 'available' : 'disabled') . "\n";
    }
    echo 'Laravel project above public folder: '
        . (is_file(dirname(__DIR__) . '/artisan') ? 'found' : 'NOT FOUND') . "\n";
    echo 'Project folder writable: ' . (is_writable(dirname(__DIR__)) ? 'yes' : 'no') . "\n";
    echo "Diagnostics complete. No deployment commands were executed.\n";
    exit(0);
}

/*
 * Single-application deployment endpoint for Trendy.
 *
 * The web root is public/, while Laravel, Composer, and Mix live one level
 * above it. Run this endpoint only from a protected deployment URL.
 */

if (function_exists('set_time_limit')) {
    set_time_limit(0);
}
$baseDir = dirname(__DIR__);
chdir($baseDir);

$write = static function (string $message): void {
    echo $message;
    flush();
};

if (!function_exists('proc_open')) {
    if (PHP_SAPI !== 'cli') {
        http_response_code(503);
    }

    $write("Redeploy cannot run because this hosting account disables PHP proc_open(). Ask the hosting provider to allow proc_open for this protected endpoint.\n");
    exit(1);
}

$lockFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'trendy-redeploy.lock';
$lock = fopen($lockFile, 'c');

if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    if (PHP_SAPI !== 'cli') {
        http_response_code(409);
    }

    $write("Another Trendy redeploy is already running.\n");
    exit(1);
}

register_shutdown_function(static function () use ($lock): void {
    flock($lock, LOCK_UN);
    fclose($lock);
});

$run = static function (string $command, string $cwd, callable $write, ?string $input = null): int {
    $process = proc_open($command, [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ], $pipes, $cwd);

    if (!is_resource($process)) {
        $write("Could not start: {$command}\n");

        return 1;
    }

    if ($input !== null) {
        fwrite($pipes[0], $input);
    }
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $exitCode = null;
    $lastOutputAt = time();

    do {
        foreach ([1, 2] as $pipeNumber) {
            while (($line = fgets($pipes[$pipeNumber])) !== false) {
                $lastOutputAt = time();
                $write($line);
            }
        }

        $status = proc_get_status($process);
        if (!$status['running']) {
            $exitCode = $status['exitcode'];
            break;
        }

        if (time() - $lastOutputAt >= 15) {
            $lastOutputAt = time();
            $write('... still running at ' . date('H:i:s') . "\n");
        }

        usleep(100000);
    } while (true);

    foreach ([1, 2] as $pipeNumber) {
        while (($line = fgets($pipes[$pipeNumber])) !== false) {
            $write($line);
        }
        fclose($pipes[$pipeNumber]);
    }

    $closeCode = proc_close($process);

    return is_int($exitCode) && $exitCode >= 0 ? $exitCode : $closeCode;
};

// Mix changes this tracked build output on the server. Preserve it privately,
// then restore only this file to HEAD so the next fast-forward pull can run.
$prepareGeneratedManifest = static function (string $baseDir, callable $write, callable $run): ?array {
    $manifest = $baseDir . '/public/mix-manifest.json';
    if (is_link($manifest) || !is_file($manifest)) {
        throw new RuntimeException('Expected a regular public/mix-manifest.json file.');
    }

    $temporary = tempnam(sys_get_temp_dir(), 'trendy-manifest-');
    if ($temporary === false) {
        throw new RuntimeException('Could not allocate a temporary manifest file.');
    }

    try {
        $exitCode = $run('git show HEAD:public/mix-manifest.json > ' . escapeshellarg($temporary), $baseDir, $write);
        if ($exitCode !== 0) {
            throw new RuntimeException('Could not read the Git manifest; no files were overwritten.');
        }

        $tracked = file_get_contents($temporary);
        $current = file_get_contents($manifest);
        if ($tracked === false || $current === false || !is_array(json_decode($tracked, true))) {
            throw new RuntimeException('Could not read a valid manifest; no files were overwritten.');
        }
        if (str_replace("\r\n", "\n", $tracked) === str_replace("\r\n", "\n", $current)) {
            return null;
        }

        $backupDir = $baseDir . '/storage/app/deploy-backups';
        if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true) && !is_dir($backupDir)) {
            throw new RuntimeException('Could not create the private manifest backup directory.');
        }
        $backup = $backupDir . '/mix-manifest-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.json';
        if (file_put_contents($backup, $current, LOCK_EX) !== strlen($current)) {
            throw new RuntimeException('Could not back up the manifest; the original was not overwritten.');
        }
        // Let Git apply its checkout filters and line endings, too.
        if ($run('git restore --source=HEAD --worktree -- public/mix-manifest.json', $baseDir, $write) !== 0) {
            copy($backup, $manifest);
            throw new RuntimeException('Could not restore the Git manifest. Backup: ' . basename($backup));
        }

        $write("Generated manifest backed up in storage/app/deploy-backups/" . basename($backup) . ".\n");
        $write("Restored only public/mix-manifest.json to HEAD for the pull.\n");

        return ['path' => $backup, 'restored_hash' => hash_file('sha256', $manifest)];
    } finally {
        unlink($temporary);
    }
};

// A newer redeploy.php may have been uploaded through cPanel to repair a
// blocked deployment. Back up that copy before restoring the tracked version,
// so a fast-forward pull can replace the script safely.
$prepareDeployedScript = static function (string $baseDir, callable $write, callable $run): ?array {
    $script = $baseDir . '/public/redeploy.php';
    if (is_link($script) || !is_file($script)) {
        throw new RuntimeException('Expected a regular public/redeploy.php file.');
    }

    $temporary = tempnam(sys_get_temp_dir(), 'trendy-redeploy-head-');
    if ($temporary === false) {
        throw new RuntimeException('Could not allocate a temporary redeploy script file.');
    }

    try {
        if ($run('git show HEAD:public/redeploy.php > ' . escapeshellarg($temporary), $baseDir, $write) !== 0) {
            throw new RuntimeException('Could not read the tracked redeploy script; no script was overwritten.');
        }
        $tracked = file_get_contents($temporary);
        $current = file_get_contents($script);
        if ($tracked === false || $current === false || !str_contains($tracked, 'eNalog redeploy revision')) {
            throw new RuntimeException('Could not read a valid tracked redeploy script; no script was overwritten.');
        }
        if (str_replace("\r\n", "\n", $tracked) === str_replace("\r\n", "\n", $current)) {
            return null;
        }

        $backupDir = $baseDir . '/storage/app/deploy-backups';
        if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true) && !is_dir($backupDir)) {
            throw new RuntimeException('Could not create the private redeploy backup directory.');
        }
        $backup = $backupDir . '/redeploy-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.php';
        if (file_put_contents($backup, $current, LOCK_EX) !== strlen($current)) {
            throw new RuntimeException('Could not back up the redeploy script; the original was not overwritten.');
        }
        if ($run('git restore --source=HEAD --worktree -- public/redeploy.php', $baseDir, $write) !== 0) {
            copy($backup, $script);
            throw new RuntimeException('Could not restore the tracked redeploy script. Backup: ' . basename($backup));
        }

        $write("Uploaded redeploy script backed up in storage/app/deploy-backups/" . basename($backup) . ".\n");
        $write("Restored only public/redeploy.php to HEAD for the pull.\n");

        return ['path' => $backup, 'restored_hash' => hash_file('sha256', $script)];
    } finally {
        unlink($temporary);
    }
};

$restorePreparedFile = static function (?array $backup, string $target, string $label, callable $write): void {
    if ($backup === null || hash_file('sha256', $target) !== $backup['restored_hash']) {
        return;
    }
    if (!copy($backup['path'], $target)) {
        $write("Could not restore the previous {$label}; its private backup is retained.\n");
    } else {
        $write("Pull failed; restored the previous {$label} from its private backup.\n");
    }
};

$findExecutable = static function (array $candidates): ?string {
    $pathCommands = [];

    foreach ($candidates as $candidate) {
        if (str_contains($candidate, DIRECTORY_SEPARATOR) && is_file($candidate) && is_executable($candidate)) {
            return $candidate;
        }

        if (!str_contains($candidate, DIRECTORY_SEPARATOR)) {
            $pathCommands[] = $candidate;
        }
    }

    // Do not use exec()/shell_exec() for discovery: many shared cPanel hosts
    // disable those functions for web requests. proc_open() resolves commands
    // on PATH when the deployment step is executed and streams any error.
    return $pathCommands[0] ?? null;
};

$npmCandidates = [
    '/opt/cpanel/ea-nodejs24/bin/npm',
    '/opt/cpanel/ea-nodejs22/bin/npm',
    '/opt/cpanel/ea-nodejs20/bin/npm',
    '/opt/alt/alt-nodejs24/root/usr/bin/npm',
    '/opt/alt/alt-nodejs22/root/usr/bin/npm',
    '/opt/alt/alt-nodejs20/root/usr/bin/npm',
    '/usr/local/bin/npm',
    '/usr/bin/npm',
];

foreach ([
    '/opt/cpanel/ea-nodejs*/bin/npm',
    '/opt/alt/alt-nodejs*/root/usr/bin/npm',
] as $pattern) {
    foreach (glob($pattern) ?: [] as $candidate) {
        $npmCandidates[] = $candidate;
    }
}

$npm = $findExecutable(array_unique($npmCandidates));

if ($npm === null) {
    $write("Could not find npm; enable Node.js 20 or newer in cPanel.\n");
    exit(127);
}

$nodeBinDir = dirname($npm);
$currentPath = (string) (getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin');
putenv('PATH=' . $nodeBinDir . PATH_SEPARATOR . $currentPath);

$npmCommand = escapeshellarg($npm);
$frontendOnly = filter_var($_GET['frontend_only'] ?? false, FILTER_VALIDATE_BOOLEAN);
$offersOnly = filter_var($_GET['offers_only'] ?? false, FILTER_VALIDATE_BOOLEAN);
// ponuda_2_only is kept as an alias: the former /ponuda-2/ offer now lives at /ponuda/.
$ponudaOnly = filter_var($_GET['ponuda_only'] ?? false, FILTER_VALIDATE_BOOLEAN)
    || filter_var($_GET['ponuda_2_only'] ?? false, FILTER_VALIDATE_BOOLEAN);
$ponudaSaraAiOnly = filter_var($_GET['ponuda_sara_ai_only'] ?? false, FILTER_VALIDATE_BOOLEAN);
$ponudeOnly = filter_var($_GET['ponude_only'] ?? false, FILTER_VALIDATE_BOOLEAN);
$alkusOnly = filter_var($_GET['alkus_only'] ?? false, FILTER_VALIDATE_BOOLEAN);
$mobileOnly = !$frontendOnly && filter_var($_GET['mobile_only'] ?? false, FILTER_VALIDATE_BOOLEAN);

$commands = [
    ['label' => 'Pulling latest Trendy code', 'command' => 'git pull --ff-only origin main'],
    ['label' => 'Clearing Blade view cache', 'command' => 'php ' . escapeshellarg($baseDir . '/artisan') . ' view:clear'],
    ['label' => 'Installing frontend dependencies', 'command' => $npmCommand . ' ci --no-audit --no-fund'],
    ['label' => 'Building frontend assets', 'command' => $npmCommand . ' run production'],
    ['label' => 'Installing SaraAI frontend dependencies', 'command' => $npmCommand . ' --prefix resources/alkus ci --no-audit --no-fund'],
    ['label' => 'Building SaraAI assets', 'command' => $npmCommand . ' --prefix resources/alkus run build:sara-ai'],
];

if ($frontendOnly) {
    // Frontend releases must not run Artisan, Composer, or database migrations.
    array_splice($commands, 1, 1);
    $write("Frontend-only redeploy: pulls code and installs/builds frontend assets only.\n");
} elseif ($mobileOnly) {
    $artisan = 'php ' . escapeshellarg($baseDir . '/artisan');
    $commands = [
        ['label' => 'Pulling latest Trendy code', 'command' => 'git pull --ff-only origin main'],
        ['label' => 'Clearing mobile API route cache', 'command' => $artisan . ' route:clear'],
        ['label' => 'Reloading mobile login settings', 'command' => $artisan . ' config:clear'],
        ['label' => 'Adding mobile login fields', 'command' => $artisan . ' migrate --database=mysql --path=database/migrations/mysql/2026_12_21_000001_add_social_login_to_users_table.php --force'],
    ];
    // The one-time account setup accepts only the precommitted bcrypt verifier over stdin.
    $verifier = $_POST['review_verifier'] ?? null;
    if (($_SERVER['HTTP_HOST'] ?? '') === 'enalog.app' && is_string($verifier)
        && hash_equals('1496344ac68600cbd114346553254d8a381ae27dae57ce8bf068ae4e7718d84d', hash('sha256', $verifier))) {
        $commands[] = ['label' => 'Preparing Apple review account',
            'command' => $artisan . ' enalog:prepare-apple-review', 'input' => $verifier];
    }
} elseif ($ponudaOnly) {
    $commands = [
        ['label' => 'Pulling latest Trendy code', 'command' => 'git pull --ff-only origin main'],
        ['label' => 'Installing dependencies for ponuda', 'command' => $npmCommand . ' --prefix resources/ponuda ci --no-audit --no-fund'],
        ['label' => 'Building ponuda assets', 'command' => $npmCommand . ' --prefix resources/ponuda run build:ponuda'],
    ];
    $write("Ponuda-only redeploy: builds /ponuda/ only.\n");
} elseif ($ponudaSaraAiOnly) {
    $commands = [
        ['label' => 'Pulling latest Trendy code', 'command' => 'git pull --ff-only origin main'],
        ['label' => 'Installing dependencies for ponuda-sara-ai', 'command' => $npmCommand . ' --prefix resources/ponuda ci --no-audit --no-fund'],
        ['label' => 'Building ponuda-sara-ai assets', 'command' => $npmCommand . ' --prefix resources/ponuda run build:ponuda-sara-ai'],
    ];
    $write("Ponuda-SaraAI-only redeploy: builds /ponuda-sara-ai/ only.\n");
} elseif ($ponudeOnly) {
    $commands = [
        ['label' => 'Pulling latest Trendy code', 'command' => 'git pull --ff-only origin main'],
        ['label' => 'Installing dependencies for ponude (CNC)', 'command' => $npmCommand . ' --prefix resources/ponude ci --no-audit --no-fund'],
        ['label' => 'Building ponude (CNC) assets', 'command' => $npmCommand . ' --prefix resources/ponude run build'],
    ];
    $write("Ponude-only redeploy: builds /ponude/ (CNC quoting) only.\n");
} elseif ($alkusOnly) {
    $commands = [
        ['label' => 'Pulling latest Trendy code', 'command' => 'git pull --ff-only origin main'],
        ['label' => 'Migrating Alküs invoice notes storage', 'command' => 'php ' . escapeshellarg($baseDir . '/artisan') . ' migrate --database=mysql --path=database/migrations/mysql/2026_12_15_000002_create_alkus_pantheon_invoice_notes_table.php --force'],
        ['label' => 'Installing dependencies for Alküs', 'command' => $npmCommand . ' --prefix resources/alkus ci --no-audit --no-fund'],
        ['label' => 'Building Alküs assets', 'command' => $npmCommand . ' --prefix resources/alkus run build'],
    ];
    $write("Alküs-only redeploy: builds /alkus-build/ only.\n");
} elseif ($offersOnly) {
    $commands = [
        ['label' => 'Pulling latest Trendy code', 'command' => 'git pull --ff-only origin main'],
        ['label' => 'Installing dependencies for offers', 'command' => $npmCommand . ' --prefix resources/ponuda ci --no-audit --no-fund'],
        ['label' => 'Building offer pages', 'command' => $npmCommand . ' run build:ponuda'],
    ];
    $write("Offers-only redeploy: builds /ponuda/, /ponuda-sara-ai/ and /ponuda-alkus/ together.\n");
}

$startedAt = time();
$manifestBackup = $mobileOnly ? null : $prepareGeneratedManifest($baseDir, $write, $run);
try {
    $scriptBackup = $prepareDeployedScript($baseDir, $write, $run);
} catch (Throwable $error) {
    $restorePreparedFile($manifestBackup, $baseDir . '/public/mix-manifest.json', 'build manifest', $write);
    throw $error;
}

foreach ($commands as $stepNumber => $step) {
    $write("\n=== {$step['label']} ===\n");
    $write("Command: {$step['command']}\n");
    $exitCode = $run($step['command'], $baseDir, $write, $step['input'] ?? null);

    if ($exitCode !== 0) {
        // A refused pull leaves the old application running: put its original
        // build manifest back, provided Git has not changed that file itself.
        if ($stepNumber === 0) {
            $restorePreparedFile($scriptBackup, $baseDir . '/public/redeploy.php', 'redeploy script', $write);
            $restorePreparedFile($manifestBackup, $baseDir . '/public/mix-manifest.json', 'build manifest', $write);
        }
        if (PHP_SAPI !== 'cli') {
            http_response_code(500);
        }
        $write("{$step['label']} failed with exit code {$exitCode}.\n");
        exit($exitCode);
    }
}

if ($mobileOnly) {
    $write("\neNalog mobile API redeploy completed successfully in " . (time() - $startedAt) . "s.\n");
    exit(0);
}

if (!$offersOnly && !$ponudaOnly && !$ponudaSaraAiOnly && !$ponudeOnly && !$alkusOnly) {
    $planScript = $baseDir . '/public/js/scripts/pages/app-production-plan.js';
    $planScriptContents = is_file($planScript) ? (string) file_get_contents($planScript) : '';
    if (strpos($planScriptContents, 'btn-potvrdi-izvoz-plana') === false
        || strpos($planScriptContents, 'production-plan-loading-overlay') === false
        || strpos($planScriptContents, 'xhr.dt error.dt draw.dt init.dt') === false) {
        $write("Deployment incomplete: production-plan JavaScript with the current loading controls was not generated.\n");
        exit(1);
    }
    $write("Production-plan JavaScript generated, including Excel export and loading controls.\n");
}

if ($alkusOnly) {
    if (!is_file($baseDir . '/public/alkus-build/index.html')) {
        $write("Deployment incomplete: /alkus-build/index.html was not generated.\n");
        exit(1);
    }
    $offerFolders = [];
} elseif ($ponudeOnly) {
    $offerFolders = ['ponude'];
} elseif ($ponudaOnly) {
    $offerFolders = ['ponuda'];
} elseif ($ponudaSaraAiOnly) {
    $offerFolders = ['ponuda-sara-ai'];
} elseif ($offersOnly) {
    $offerFolders = ['ponuda', 'ponuda-sara-ai', 'ponuda-alkus'];
} else {
    // The full app redeploy does not build offers; it only checks the main offer exists.
    $offerFolders = ['ponuda'];
}
foreach ($offerFolders as $offerFolder) {
    if (!is_file($baseDir . '/public/' . $offerFolder . '/index.html')) {
        $write("Deployment incomplete: /{$offerFolder}/index.html was not generated.\n");
        exit(1);
    }
}

// The former /ponuda-2/ offer moved to /ponuda/: replace its old build with a redirect.
if ($ponudaOnly || $offersOnly) {
    $retiredOffer = $baseDir . '/public/ponuda-2';
    if (is_dir($retiredOffer)) {
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($retiredOffer, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($entries as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
    } else {
        mkdir($retiredOffer, 0755, true);
    }
    file_put_contents(
        $retiredOffer . '/index.html',
        "<!doctype html>\n<meta charset=\"utf-8\">\n<meta http-equiv=\"refresh\" content=\"0; url=../ponuda/\">\n"
        . "<link rel=\"canonical\" href=\"../ponuda/\">\n<a href=\"../ponuda/\">/ponuda/</a>\n"
    );
    $write("Retired /ponuda-2/: it now redirects to /ponuda/.\n");
}

if ($alkusOnly) {
    if (filter_var($_GET['verify_alkus_test_clone'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
        try {
            require_once $baseDir . '/vendor/autoload.php';
            $app = require $baseDir . '/bootstrap/app.php';
            $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $connection = $app->make(\App\Services\Alkus\PantheonInvoices::class)->db();
            $database = $connection->selectOne('SELECT DB_NAME() AS name')->name ?? null;
        } catch (Throwable $error) {
            $write("Alküs test clone check failed: could not query Pantheon.\n");
            exit(1);
        }

        if ($database !== 'BA_ALKUSKRESEVO_TEST_CLONE') {
            $write("Alküs test clone check failed: Pantheon returned a different database.\n");
            exit(1);
        }
        $write("Alküs Pantheon connection verified against BA_ALKUSKRESEVO_TEST_CLONE.\n");
    }

    $write("\nAlküs aplikacija je spremna: /alkus.\n");
} else {
    $write(count($offerFolders) === 1
        ? "\nOffer page is ready: /{$offerFolders[0]}/.\n"
        : "\nOffer pages are ready: /" . implode('/, /', $offerFolders) . "/.\n");
}
$write("\nTrendy redeploy completed successfully in " . (time() - $startedAt) . "s.\n");
