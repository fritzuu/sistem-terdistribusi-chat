<?php

declare(strict_types=1);

$root = dirname(__DIR__);

require_once $root . '/src/Env.php';
require_once $root . '/src/TimeIso.php';
require_once $root . '/src/ClockSync.php';
require_once $root . '/src/BerkeleySync.php';
require_once $root . '/src/Database.php';
require_once $root . '/src/Response.php';
require_once $root . '/src/Router.php';

spl_autoload_register(function (string $class): void {
    $root = dirname(__DIR__);
    $prefixes = [
        'Controllers\\' => $root . '/src/Controllers/',
        'Models\\'      => $root . '/src/Models/',
        ''              => $root . '/src/',
    ];
    foreach ($prefixes as $prefix => $dir) {
        if ($prefix === '' || str_starts_with($class, $prefix)) {
            $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
            $file = $dir . $relative . '.php';
            if (is_file($file)) {
                require_once $file;
                return;
            }
        }
    }
});

set_error_handler(function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(function (Throwable $e): void {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');

    $debug = (Env::get('APP_DEBUG', 'false') === 'true');
    $payload = ['error' => 'Terjadi kesalahan pada server.'];
    if ($debug) {
        $payload['debug'] = [
            'message' => $e->getMessage(),
            'file'    => $e->getFile(),
            'line'    => $e->getLine(),
        ];
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
});