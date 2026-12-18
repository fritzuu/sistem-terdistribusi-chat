<?php

declare(strict_types=1);

/**
 * Clock synchronization helpers.
 *
 * Implements the two classic LAN/internet time-sync algorithms used in the
 * project report:
 *
 *  - Cristian's algorithm: a client asks a time server for its clock, measures
 *    the round-trip and assumes the reply took half of it, deriving an offset
 *    between the local clock and the reference (cloud) clock.
 *
 *  - NTP (Network Time Protocol): the same idea with four timestamps
 *    (t0 origin, t1 receive, t2 transmit, t3 destination) to cancel the
 *    asymmetry of the two network legs, yielding both offset and delay.
 *
 * The reference clock is the cloud database server time (`SELECT now()`), which
 * is the single source of truth for the distributed system. Clients use the
 * computed offset to produce a corrected Coordinate Universal Time (UTC).
 */
final class ClockSync
{
    /**
     * Cristian's algorithm.
     *
     * Assumes the one-way delay on the round trip is symmetric, so the server
     * time at the instant the client receives the reply is
     * `serverTime + (t1 - t0) / 2`.
     *
     * @param int $t0 client time (ms) just before sending the request
     * @param int $t1 client time (ms) upon receiving the reply
     * @param int $serverTime server clock (ms) sampled while handling the request
     * @return array{offset:int, rtt:int, corrected_ms:int}
     */
    public static function cristian(int $t0, int $t1, int $serverTime): array
    {
        $rtt = max(0, $t1 - $t0);
        $estimatedServerNow = $serverTime + intdiv($rtt, 2);
        $offset = $estimatedServerNow - $t1;

        return [
            'offset'        => $offset,
            'rtt'           => $rtt,
            'corrected_ms'  => $t1 + $offset,
        ];
    }

    /**
     * NTP offset & delay from four timestamps.
     *
     *   offset = ((t1 - t0) + (t2 - t3)) / 2
     *   delay  = (t3 - t0) - (t2 - t1)
     *
     * @param int $t0 client send time (ms)
     * @param int $t1 server receive time (ms)
     * @param int $t2 server transmit time (ms)
     * @param int $t3 client receive time (ms)
     * @return array{offset:int, delay:int}
     */
    public static function ntp(int $t0, int $t1, int $t2, int $t3): array
    {
        $offset = intdiv(($t1 - $t0) + ($t2 - $t3), 2);
        $delay  = max(0, ($t3 - $t0) - ($t2 - $t1));

        return ['offset' => $offset, 'delay' => $delay];
    }

    /**
     * Combine several samples into one reliable offset.
     *
     * Filters out samples whose round trip is above the median RTT (outliers),
     * then averages the remaining offsets. This mirrors NTP's clock-selection
     * step in a simplified form.
     *
     * @param list<int> $offsets
     * @param list<int> $rtts
     */
    public static function bestOffset(array $offsets, array $rtts): int
    {
        if ($offsets === []) {
            return 0;
        }
        $sorted = $rtts;
        sort($sorted);
        $median = $sorted[intdiv(count($sorted), 2)];

        $kept = [];
        foreach ($offsets as $i => $offset) {
            if ($rtts[$i] <= $median) {
                $kept[] = $offset;
            }
        }
        if ($kept === []) {
            $kept = $offsets;
        }
        return intdiv(array_sum($kept), count($kept));
    }

    /** Current client wall clock in milliseconds. */
    public static function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    /** Format an epoch (ms) as an ISO 8601 UTC string. */
    public static function toUtc(int $epochMs): string
    {
        return gmdate('Y-m-d\TH:i:s', intdiv($epochMs, 1000))
            . sprintf('.%03dZ', $epochMs % 1000);
    }
}
