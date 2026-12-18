<?php

declare(strict_types=1);

/**
 * Berkeley Clock Synchronization — inti algoritma (Tugas 2 Sistem Terdistribusi).
 *
 * Model master–slave tanpa waktu absolut eksternal:
 *  - Master menjadi koordinator, meminta waktu logis tiap slave.
 *  - Untuk setiap slave:  offset = t_slave - ((t1 + t3) / 2)
 *    dengan t1 = waktu master sebelum komunikasi, t3 = waktu master sesudahnya.
 *  - average_offset = jumlah seluruh offset / jumlah node
 *    (offset master dihitung 0).
 *  - correction untuk slave = average_offset - offset_slave.
 *  - Master menambahkan average_offset ke clock_offset-nya sendiri.
 *
 * Semua waktu dalam milidetik (integer) agar bebas galat floating point.
 */
final class BerkeleySync
{
    /** Simpangan satu slave relatif terhadap titik tengah jendela komunikasi master. */
    public static function offset(int $tSlave, int $t1, int $t3): int
    {
        return $tSlave - intdiv($t1 + $t3, 2);
    }

    /**
     * Rata-rata offset seluruh node. Offset master = 0 wajib ikut dihitung.
     *
     * @param list<int> $slaveOffsets
     */
    public static function averageOffset(array $slaveOffsets): int
    {
        $offsets = array_merge([0], $slaveOffsets);
        return intdiv(array_sum($offsets), count($offsets));
    }

    /** Koreksi yang dikirim ke slave = average_offset - offset_slave. */
    public static function correction(int $averageOffset, int $slaveOffset): int
    {
        return $averageOffset - $slaveOffset;
    }

    /** Waktu logis setelah koreksi (clock_offset + correction). */
    public static function applyCorrection(int $clockOffset, int $correction): int
    {
        return $clockOffset + $correction;
    }

    /** Waktu di wall clock lokal, milidetik. */
    public static function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    /** Format epoch (ms) sebagai ISO 8601 UTC. */
    public static function toUtc(int $epochMs): string
    {
        return gmdate('Y-m-d\TH:i:s', intdiv($epochMs, 1000))
            . sprintf('.%03dZ', $epochMs % 1000);
    }
}
