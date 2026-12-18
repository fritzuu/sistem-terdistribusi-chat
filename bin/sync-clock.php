<?php

declare(strict_types=1);

/**
 * DEMO SINKRONISASI WAKTU — UAS Sistem Terdistribusi.
 *
 * Menjalankan Cristian's Algorithm terhadap Cloud Database (Supabase) sebagai
 * time server, lalu menampilkan offset dan Coordinate Universal Time (UTC)
 * yang sudah dikoreksi.
 *
 * Pakai:
 *   cd sistem-terdistribusi-chat
 *   php bin/sync-clock.php                 # default: langsung ke cloud DB
 *   php bin/sync-clock.php --via-url http://127.0.0.1:8000
 */

require __DIR__ . '/../src/bootstrap.php';

Env::load(dirname(__DIR__) . '/.env');
date_default_timezone_set('UTC');

$viaUrl = null;
foreach ($argv as $i => $arg) {
    if ($arg === '--via-url' && isset($argv[$i + 1])) {
        $viaUrl = rtrim($argv[$i + 1], '/');
    }
}

function fetchServerMs(?string $viaUrl): int
{
    if ($viaUrl !== null) {
        $json = @file_get_contents($viaUrl . '/api/time');
        $data = json_decode($json === false ? '' : $json, true);
        if (!is_array($data) || !isset($data['server_time_ms'])) {
            fwrite(STDERR, "Gagal ambil /api/time dari $viaUrl\n");
            exit(1);
        }
        return (int) $data['server_time_ms'];
    }
    $db = Database::connection();
    return (int) round(((float) $db->query('SELECT extract(epoch FROM now()) AS e')->fetch()['e']) * 1000);
}

$offsets = [];
$rtts = [];
$samples = 5;

echo "== Cristian's Algorithm: sinkronisasi ke cloud DB ==\n";
for ($i = 1; $i <= $samples; $i++) {
    $t0 = ClockSync::nowMs();
    $serverMs = fetchServerMs($viaUrl);
    $t1 = ClockSync::nowMs();

    $result = ClockSync::cristian($t0, $t1, $serverMs);
    $offsets[] = $result['offset'];
    $rtts[] = $result['rtt'];

    printf(
        "sample #%d  rtt=%4d ms  offset=%+5d ms  server=%s\n",
        $i,
        $result['rtt'],
        $result['offset'],
        ClockSync::toUtc($result['corrected_ms'])
    );
    usleep(150_000);
}

$best = ClockSync::bestOffset($offsets, $rtts);
$localNow = ClockSync::nowMs();

echo "\n-- Hasil --\n";
printf("Offset terpilih (median-RTT) : %+d ms\n", $best);
printf("Jam lokal                    : %s\n", ClockSync::toUtc($localNow));
printf("UTC terkoreksi (sinkron)     : %s\n", ClockSync::toUtc($localNow + $best));
