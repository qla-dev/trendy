<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('X-Accel-Buffering: no');
}

if (function_exists('set_time_limit')) {
    set_time_limit(0);
}

set_exception_handler(static function (Throwable $error): void {
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        http_response_code(500);
    }
    echo "\nSaraAI redeploy nije uspio. " . $error->getMessage() . "\n";
    exit(1);
});

$project = dirname(__DIR__);
$frontend = $project . '/resources/alkus';
$target = __DIR__ . '/sara-ai-build';

if (!is_file($project . '/artisan') || !is_file($frontend . '/package-lock.json')) {
    throw new RuntimeException('Laravel projekat ili SaraAI izvori nisu pronađeni.');
}
if (!function_exists('proc_open')) {
    throw new RuntimeException('Hosting je isključio PHP funkciju proc_open.');
}

$lock = fopen(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'trendy-redeploy.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    if (PHP_SAPI !== 'cli') {
        http_response_code(409);
    }
    echo "Drugi Trendy redeploy je već pokrenut.\n";
    exit(1);
}

$npm = PHP_OS_FAMILY === 'Windows' ? 'npm.cmd' : 'npm';
if (PHP_OS_FAMILY === 'Windows') {
    foreach (explode(PATH_SEPARATOR, getenv('PATH') ?: '') as $directory) {
        $candidate = rtrim($directory, '\\"') . DIRECTORY_SEPARATOR . $npm;
        if (is_file($candidate)) {
            $npm = $candidate;
            break;
        }
    }
}
foreach ([24, 22, 20] as $version) {
    foreach (["/opt/cpanel/ea-nodejs$version/bin/npm", "/opt/alt/alt-nodejs$version/root/usr/bin/npm"] as $candidate) {
        if (is_file($candidate) && is_executable($candidate)) {
            $npm = $candidate;
            putenv('PATH=' . dirname($npm) . PATH_SEPARATOR . (getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin'));
            break 2;
        }
    }
}

$run = static function (array $arguments) use ($npm, $frontend): void {
    $command = array_merge([$npm], $arguments);
    if (PHP_OS_FAMILY === 'Windows') {
        $command = implode(' ', array_map('escapeshellarg', $command));
    }
    $process = proc_open($command, [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['redirect', 1],
    ], $pipes, $frontend);

    if (!is_resource($process)) {
        throw new RuntimeException('Nije moguće pokrenuti npm.');
    }
    fclose($pipes[0]);
    while (($line = fgets($pipes[1])) !== false) {
        echo $line;
        flush();
    }
    fclose($pipes[1]);
    $exitCode = proc_close($process);
    if ($exitCode !== 0) {
        throw new RuntimeException("npm {$arguments[0]} završio je s kodom $exitCode.");
    }
};

$stage = $project . '/storage/app/sara-ai-build-' . bin2hex(random_bytes(8));
if (!mkdir($stage, 0700)) {
    throw new RuntimeException('Privremeni direktorij za build nije moguće kreirati.');
}

try {
    while (ob_get_level() > 0 && ob_end_flush()) {
    }
    ob_implicit_flush(true);

    echo "=== Instalacija SaraAI zavisnosti ===\n";
    $run(['ci', '--include=dev', '--no-audit', '--no-fund']);

    echo "\n=== SaraAI build ===\n";
    $run(['run', 'build:sara-ai', '--', '--outDir', $stage]);

    $manifestPath = $stage . '/.vite/manifest.json';
    $manifest = is_file($manifestPath) ? json_decode(file_get_contents($manifestPath), true) : null;
    if (!isset($manifest['src/sara-ai.tsx']['file'])) {
        throw new RuntimeException('Build nema valjan SaraAI manifest.');
    }

    foreach ($manifest as $asset) {
        foreach (array_merge([$asset['file']], $asset['css'] ?? [], $asset['assets'] ?? []) as $path) {
            if (!str_starts_with($path, 'assets/') || basename($path) !== substr($path, 7) || !is_file($stage . '/' . $path)) {
                throw new RuntimeException('Datoteka iz SaraAI manifesta nije pronađena.');
            }
        }
    }

    foreach ([$target . '/assets', $target . '/.vite'] as $directory) {
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('Odredišni direktorij za SaraAI nije moguće kreirati.');
        }
    }

    // Keep earlier hashed assets available to open pages and publish the new manifest last.
    foreach (glob($stage . '/assets/*', GLOB_NOSORT) ?: [] as $asset) {
        if (!chmod($asset, 0644) || !rename($asset, $target . '/assets/' . basename($asset))) {
            throw new RuntimeException('SaraAI datoteke nije moguće objaviti.');
        }
    }
    if (!chmod($manifestPath, 0644) || !rename($manifestPath, $target . '/.vite/manifest.json')) {
        throw new RuntimeException('SaraAI manifest nije moguće objaviti.');
    }

    echo "\nSaraAI build je spreman. Otvori /app/sara-ai.\n";
} finally {
    foreach (glob($stage . '/assets/*', GLOB_NOSORT) ?: [] as $asset) {
        if (is_file($asset)) {
            unlink($asset);
        }
    }
    if (is_file($stage . '/.vite/manifest.json')) {
        unlink($stage . '/.vite/manifest.json');
    }
    foreach ([$stage . '/assets', $stage . '/.vite', $stage] as $directory) {
        if (is_dir($directory)) {
            rmdir($directory);
        }
    }
    flock($lock, LOCK_UN);
    fclose($lock);
}
