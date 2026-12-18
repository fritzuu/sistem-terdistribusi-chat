<?php

declare(strict_types=1);

/**
 * SLAVE — Berkeley Clock Synchronization (TCP).
 *
 * Slave terhubung ke IP master, menerima SYNC_REQUEST, membalas waktu logisnya,
 * menerima SYNC_CORRECTION, memperbarui clock_offset, lalu membalas
 * SYNCHRONIZED. Jam sistem operasi tidak diubah — hanya clock_offset (waktu
 * logis) yang dikoreksi, sesuai laporan Tugas 2.
 *
 * Jalankan:  php bin/berkeley-slave.php <MASTER_IP> [port] [skew_ms]
 * Contoh:    php bin/berkeley-slave.php 127.0.0.1 5000 1500
 *            (skew_ms mensimulasikan jam slave yang lebih cepat 1,5 detik)
 */

require __DIR__ . '/../src/BerkeleySync.php';

$masterIp = $argv[1] ?? '127.0.0.1';
$port = (int) ($argv[2] ?? 5000);
$skew = (int) ($argv[3] ?? 0);   // simulasi jam lokal meleset

$clockOffset = 0;

$conn = stream_socket_client("tcp://$masterIp:$port", $errno, $errstr, 5);
if (!$conn) {
    fwrite(STDERR, "Gagal konek ke master $masterIp:$port — $errstr ($errno)\n");
    exit(1);
}
stream_set_blocking($conn, false);

echo "== BERKELEY SLAVE ==\nTerhubung ke $masterIp:$port (skew simulasi {$skew}ms)\n";

$buffer = '';
$deadline = microtime(true) + 90;
while (microtime(true) < $deadline) {
    $chunk = fread($conn, 8192);
    if ($chunk === false || $chunk === '') {
        usleep(30_000);
        continue;
    }
    $buffer .= $chunk;
    while (($pos = strpos($buffer, "\n")) !== false) {
        $line = substr($buffer, 0, $pos);
        $buffer = substr($buffer, $pos + 1);
        $msg = json_decode(trim($line), true);
        if (!is_array($msg)) {
            continue;
        }

        switch ($msg['type'] ?? '') {
            case 'SYNC_REQUEST':
                // kirim waktu logis = wall clock + skew + clock_offset
                $logical = BerkeleySync::nowMs() + $skew + $clockOffset;
                fwrite($conn, json_encode(['type' => 'SYNC_RESPONSE', 't_slave' => $logical]) . "\n");
                echo "SYNC_REQUEST diterima → kirim t_slave=$logical\n";
                break;

            case 'SYNC_CORRECTION':
                $corr = (int) ($msg['correction'] ?? 0);
                $clockOffset = BerkeleySync::applyCorrection($clockOffset, $corr);
                fwrite($conn, json_encode(['type' => 'SYNCHRONIZED', 'clock_offset' => $clockOffset]) . "\n");
                printf("SYNC_CORRECTION=%+d ms → clock_offset=%+d ms → SYNCHRONIZED\n", $corr, $clockOffset);
                $logicalNow = BerkeleySync::nowMs() + $skew + $clockOffset;
                echo "Waktu logis slave sekarang = " . BerkeleySync::toUtc($logicalNow) . "\n";
                fclose($conn);
                exit(0);

            case 'REJECT':
                fwrite(STDERR, "Ditolak master: " . ($msg['reason'] ?? '') . "\n");
                exit(1);
        }
    }
}

fwrite(STDERR, "Timeout menunggu master.\n");
exit(1);
