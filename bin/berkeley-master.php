<?php

declare(strict_types=1);

/**
 * MASTER — Berkeley Clock Synchronization (TCP, port 5000).
 *
 * Alur (sesuai laporan Tugas 2):
 *  a. Master menerima koneksi 1–4 slave.
 *  b. Master mengirim SYNC_REQUEST + timestamp pengiriman (t1).
 *  c. Slave membalas timestamp waktu logisnya (t_slave).
 *  d. Master mencatat t3, menghitung offset tiap slave & rata-rata offset.
 *  e. Master mengirim SYNC_CORRECTION (average_offset - offset_slave).
 *  f. Master & slave memperbarui clock_offset; slave balas SYNCHRONIZED.
 *
 * Jalankan:  php bin/berkeley-master.php [port]
 */

require __DIR__ . '/../src/BerkeleySync.php';

$port = (int) ($argv[1] ?? 5000);
$maxSlaves = 4;
$firstWait = 60;   // detik menunggu slave pertama
$joinWindow = 20;  // detik jendela setelah slave pertama

$server = stream_socket_server("tcp://0.0.0.0:$port", $errno, $errstr);
if (!$server) {
    fwrite(STDERR, "Gagal membuka server: $errstr ($errno)\n");
    exit(1);
}
stream_set_blocking($server, false);

function sendJson($conn, array $msg): void
{
    fwrite($conn, json_encode($msg, JSON_UNESCAPED_UNICODE) . "\n");
}

/** Baca satu baris JSON dari koneksi non-blocking; null bila belum lengkap. */
function readJson($conn): ?array
{
    static $buffers = [];
    $id = (int) $conn;
    $buffers[$id] ??= '';
    $chunk = fread($conn, 8192);
    if ($chunk === false || $chunk === '') {
        return null;
    }
    $buffers[$id] .= $chunk;
    if (!str_contains($buffers[$id], "\n")) {
        return null;
    }
    [$line, $rest] = explode("\n", $buffers[$id], 2);
    $buffers[$id] = $rest;
    $data = json_decode(trim($line), true);
    return is_array($data) ? $data : null;
}

echo "== BERKELEY MASTER ==\nListening on 0.0.0.0:$port (maks $maxSlaves slave)\n";
echo "Menunggu slave pertama (maks {$firstWait}s)...\n";

$slaves = [];         // resource => ['remote'=>..., 'offset'=>int]
$phase = 'accept-first';
$firstAt = null;
$deadline = time() + $firstWait;
$masterOffset = 0;    // clock_offset master

while (true) {
    while ($conn = @stream_socket_accept($server, 0)) {
        if (count($slaves) >= $maxSlaves) {
            sendJson($conn, ['type' => 'REJECT', 'reason' => 'slave penuh']);
            fclose($conn);
            continue;
        }
        stream_set_blocking($conn, false);
        $name = stream_socket_get_name($conn, true);
        $slaves[(int) $conn] = ['conn' => $conn, 'remote' => $name, 'offset' => null];
        echo "slave terhubung: $name (total " . count($slaves) . ")\n";
        if ($phase === 'accept-first') {
            $phase = 'join-window';
            $firstAt = time();
            echo "slave pertama masuk; jendela {$joinWindow}s untuk slave lain...\n";
        }
    }

    if ($phase === 'accept-first' && time() > $deadline) {
        fwrite(STDERR, "Timeout: tidak ada slave terhubung.\n");
        exit(1);
    }
    if ($phase === 'join-window' && time() > $firstAt + $joinWindow) {
        break;
    }
    usleep(50_000);
}

if ($slaves === []) {
    fwrite(STDERR, "Tidak ada slave.\n");
    exit(1);
}

echo "\nMulai sinkronisasi dengan " . count($slaves) . " slave...\n";

// b. Kirim SYNC_REQUEST + t1; c. tunggu t_slave; catat t3
foreach ($slaves as $id => &$s) {
    $t1 = BerkeleySync::nowMs();
    sendJson($s['conn'], ['type' => 'SYNC_REQUEST', 't1' => $t1]);

    $reply = null;
    $waitUntil = microtime(true) + 5.0;
    while (microtime(true) < $waitUntil) {
        $reply = readJson($s['conn']);
        if ($reply !== null) {
            break;
        }
        usleep(30_000);
    }
    $t3 = BerkeleySync::nowMs();

    if ($reply === null || ($reply['type'] ?? '') !== 'SYNC_RESPONSE' || !isset($reply['t_slave'])) {
        echo "  {$s['remote']}: tidak merespons / tidak valid, diabaikan.\n";
        fclose($s['conn']);
        unset($slaves[$id]);
        continue;
    }

    $s['offset'] = BerkeleySync::offset((int) $reply['t_slave'], $t1, $t3);
    printf("  %s: t_slave=%d offset=%+d ms\n", $s['remote'], $reply['t_slave'], $s['offset']);
}
unset($s);

if ($slaves === []) {
    fwrite(STDERR, "Semua slave gagal. Sinkronisasi dibatalkan.\n");
    exit(1);
}

// d. rata-rata offset (master = 0)
$offsets = array_map(fn (array $s): int => (int) $s['offset'], array_values($slaves));
$avg = BerkeleySync::averageOffset($offsets);
$masterOffset = BerkeleySync::applyCorrection($masterOffset, $avg);

echo "\nRata-rata offset (average_offset) = " . sprintf('%+d', $avg) . " ms\n";

// e. kirim SYNC_CORRECTION; f. terima SYNCHRONIZED
foreach ($slaves as $s) {
    $corr = BerkeleySync::correction($avg, (int) $s['offset']);
    sendJson($s['conn'], ['type' => 'SYNC_CORRECTION', 'correction' => $corr]);
    printf("  → %s: correction=%+d ms\n", $s['remote'], $corr);

    $waitUntil = microtime(true) + 5.0;
    while (microtime(true) < $waitUntil) {
        $ack = readJson($s['conn']);
        if ($ack !== null) {
            echo "  ← {$s['remote']}: " . ($ack['type'] ?? '?') . "\n";
            break;
        }
        usleep(30_000);
    }
    fclose($s['conn']);
}

echo "\nMaster clock_offset sekarang = " . sprintf('%+d', $masterOffset) . " ms\n";
echo "Waktu logis master = " . BerkeleySync::toUtc(BerkeleySync::nowMs() + $masterOffset) . "\n";
echo "Sinkronisasi selesai.\n";
