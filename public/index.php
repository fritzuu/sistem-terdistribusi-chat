<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Controllers\AuthController;
use Controllers\BackupController;
use Controllers\MessageController;

Env::load(dirname(__DIR__) . '/.env');
date_default_timezone_set(Env::get('APP_TIMEZONE', 'UTC'));

$router = new Router();

// ---- Health ----
$router->register('GET', '/health', function (): void {
    $dbOk = false;
    try {
        Database::connection()->query('SELECT 1');
        $dbOk = true;
    } catch (Throwable) {
        $dbOk = false;
    }
    Response::json([
        'status' => 'ok',
        'app'    => Env::get('APP_NAME', ''),
        'db'     => $dbOk,
        'time'   => gmdate('c'),
    ]);
});

// ---- Time synchronization (Cristian / NTP) ----
$router->register('GET', '/api/time', function (): void {
    $db = Database::connection();
    $serverMs = (int) round(((float) $db->query('SELECT extract(epoch FROM now()) AS e')->fetch()['e']) * 1000);
    Response::json([
        'server_time_ms' => $serverMs,
        'server_time'    => ClockSync::toUtc($serverMs),
        'client_time_ms' => ClockSync::nowMs(),
    ]);
});

$router->register('POST', '/api/ntp', function (): void {
    $t1 = ClockSync::nowMs();
    $db = Database::connection();
    $serverMs = (int) round(((float) $db->query('SELECT extract(epoch FROM now()) AS e')->fetch()['e']) * 1000);
    $t2 = ClockSync::nowMs();

    $body = Response::body();
    $t0 = isset($body['t0']) ? (int) $body['t0'] : $t1;
    $t3 = ClockSync::nowMs();

    Response::json([
        't0'     => $t0,
        't1'     => $t1,
        't2'     => $t2,
        't3'     => $t3,
        'server' => ClockSync::ntp($t0, $t1, $t2, $t3),
        'server_time' => ClockSync::toUtc($serverMs),
    ]);
});

// ---- UI ----
$router->register('GET', '/', function (): void {
    header('Content-Type: text/html; charset=utf-8');
    readfile(dirname(__DIR__) . '/views/app.html');
    exit;
});

// ---- Auth ----
$auth = new AuthController();
$router->register('POST', '/api/register', [$auth, 'register']);
$router->register('POST', '/api/login', [$auth, 'login']);
$router->register('GET', '/api/me', [$auth, 'me']);
$router->register('POST', '/api/logout', [$auth, 'logout']);

// ---- Messaging ----
$msg = new MessageController();
$router->register('GET', '/api/conversations', [$msg, 'list']);
$router->register('POST', '/api/conversations', [$msg, 'open']);
$router->register('GET', '/api/conversations/{id}/messages', [$msg, 'messages']);
$router->register('POST', '/api/conversations/{id}/messages', [$msg, 'send']);
$router->register('GET', '/api/conversations/{id}/sync', [$msg, 'sync']);

// ---- Users (peer picker) ----
$router->register('GET', '/api/users', function (): void {
    $me = Auth::requireUser();
    $stmt = Database::connection()->prepare(
        'SELECT id, username, nama FROM users WHERE id <> ? ORDER BY nama'
    );
    $stmt->execute([$me['id']]);
    Response::json(['users' => $stmt->fetchAll()]);
});

// ---- Backup ----
$backup = new BackupController();
$router->register('GET', '/api/backups', [$backup, 'list']);
$router->register('POST', '/api/backup', [$backup, 'create']);
$router->register('POST', '/api/restore', [$backup, 'restore']);

$router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);