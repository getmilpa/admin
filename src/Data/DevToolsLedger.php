<?php

/**
 * This file is part of Milpa Admin — the administration panel of the Milpa PHP framework.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/admin
 */

declare(strict_types=1);

namespace Milpa\Admin\Data;

use Milpa\EventStore\DeltaCodec;
use Milpa\EventStore\Event;

/**
 * Read the file behind the Dev tools views without changing the agent's replay contract.
 *
 * The lock covers the size check. Blank lines carry no fact, malformed lines count once, and
 * valid events keep their original order at equal sequence numbers. A missing file is an empty ledger.
 * The registered stores have their own replay rules and never enter this reader.
 *
 * @internal
 */
final class DevToolsLedger
{
    /**
     * For a timeline, retain only the requested stream. Every line still goes through validation
     * so the unreadable count agrees with the overview, including faults on unrelated streams.
     *
     * @return array{streams: array<string, list<Event>>, unreadable: int}
     */
    public static function read(string $path, ?string $only = null): array
    {
        if (!is_file($path)) {
            return ['streams' => [], 'unreadable' => 0];
        }
        $handle = fopen($path, 'rb') ?: throw new \RuntimeException("Unable to open event store file: {$path}");

        try {
            flock($handle, LOCK_SH) ?: throw new \RuntimeException("Unable to lock event store file: {$path}");

            $stat = fstat($handle) ?: throw new \RuntimeException('Unable to measure the ledger.');
            flock($handle, LOCK_UN) ?: throw new \RuntimeException('Unable to release the ledger.');

            $digest = self::fingerprint($handle, $stat['size']);
            $seen = hash_init('xxh128');
            $view = self::streams($handle, $only, $stat['size'], $seen);
            clearstatcache(true, $path);
            $current = @stat($path);
            if ((fstat($handle)['size'] ?? -1) < $stat['size']
                || ($current['ino'] ?? null) !== $stat['ino'] || $current['dev'] !== $stat['dev']
                || hash_final($seen) !== $digest || self::fingerprint($handle, $stat['size']) !== $digest) {
                throw new \RuntimeException('Ledger changed during the Dev tools read.');
            }

            return $view;
        } finally {
            fclose($handle);
        }
    }

    /**
     * Compare the original prefix independently of any later appends. A same-size
     * rewrite can have the same file timestamp, even after clearing the stat cache.
     *
     * @param resource $handle
     */
    private static function fingerprint($handle, int $size): string
    {
        $hash = hash_init('xxh128');
        if (!rewind($handle) || hash_update_stream($hash, $handle, $size) !== $size || !rewind($handle)) {
            throw new \RuntimeException('Incomplete ledger snapshot.');
        }

        return hash_final($hash);
    }

    /**
     * @param resource $handle
     *
     * @return array{streams: array<string, list<Event>>, unreadable: int}
     */
    private static function streams($handle, ?string $only, int $end, \HashContext $seen): array
    {
        $streams = [];
        $unreadable = 0;
        $codec = class_exists(DeltaCodec::class) ? new DeltaCodec(['session.model_called' => ['messages', 'window']]) : null;
        while (($remaining = $end - ftell($handle)) > 0) {
            $line = stream_get_line($handle, $remaining, "\n");
            if ($line === false) {
                throw new \RuntimeException('Unable to finish the ledger snapshot.');
            }
            // stream_get_line removes the delimiter, except at an unterminated boundary.
            hash_update($seen, \strlen($line) === $remaining ? $line : $line . "\n");
            if (strspn($line, " \r\n\t") === \strlen($line)) {
                continue;
            }
            $event = self::decodeLine($line, $codec);
            if ($event === null) {
                ++$unreadable;
            } elseif ($only === null || $event->streamId === $only) {
                $streams[$event->streamId][] = $event;
            }
        }

        foreach ($streams as &$events) {
            usort($events, static fn (Event $a, Event $b): int => $a->seq <=> $b->seq);
        }

        return ['streams' => $streams, 'unreadable' => $unreadable];
    }

    /**
     * The reducer and the projector ignore model input. Preserve the event itself for counts, order,
     * dates and adjacency. Only the file view drops the body. No stored or injected event is changed.
     *
     * Verify the complete row before dropping model input. The codec forgets its bases after a
     * corrupt event, so each dependent delta is unreadable until a fresh literal arrives. Never
     * retry a rejected envelope as legacy JSON, even if both reserved fields look empty.
     */
    private static function decodeLine(string $line, ?DeltaCodec $codec): ?Event
    {
        try {
            $row = self::logicalRow($line, $codec);
            if (!isset($row['stream_id'], $row['type'], $row['payload'], $row['seq'])
                || !\is_string($row['stream_id']) || !\is_string($row['type'])
                || !\is_array($row['payload']) || !\is_int($row['seq'])
                || (isset($row['recorded_at']) && !\is_string($row['recorded_at']))
            ) {
                return null;
            }

            foreach ($row['payload'] as $key => $_) {
                if (!\is_string($key)) {
                    return null;
                }
            }

            return Event::fromArray([
                'stream_id' => $row['stream_id'],
                'type' => $row['type'],
                'payload' => $row['type'] === 'session.model_called' ? [] : $row['payload'],
                'seq' => $row['seq'],
                'recorded_at' => $row['recorded_at'] ?? null,
            ]);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * A legacy installation cannot safely expand an envelope, even a literal one.
     *
     * @return array<string, mixed>|null
     */
    private static function logicalRow(string $line, ?DeltaCodec $codec): ?array
    {
        if ($codec !== null) {
            return $codec->decode($line);
        }
        $row = json_decode($line, true, flags: \JSON_THROW_ON_ERROR);

        return \is_array($row) && !\array_key_exists('v', $row) && !\array_key_exists('codec', $row) ? $row : null;
    }
}
