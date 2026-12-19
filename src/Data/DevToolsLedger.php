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

use Milpa\EventStore\Event;

/**
 * Read the file behind the Dev tools views without changing the agent's replay contract.
 *
 * One shared lock covers a single pass. Blank lines carry no fact, malformed lines count once, and
 * valid events keep their original order at equal sequence numbers. A missing file is an empty ledger.
 * The registered stores have their own replay rules and never enter this reader.
 *
 * @internal
 */
final class DevToolsLedger
{
    /**
     * Read the session streams for the overview and the timeline.
     *
     * @return array{streams: array<string, list<Event>>, unreadable: int}
     */
    public static function read(string $path): array
    {
        if (!is_file($path)) {
            return ['streams' => [], 'unreadable' => 0];
        }
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new \RuntimeException(\sprintf('Unable to open event store file: %s', $path));
        }

        try {
            if (!flock($handle, LOCK_SH)) {
                throw new \RuntimeException(\sprintf('Unable to lock event store file: %s', $path));
            }

            return self::streams($handle);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * @param resource $handle
     *
     * @return array{streams: array<string, list<Event>>, unreadable: int}
     */
    private static function streams($handle): array
    {
        $streams = [];
        $unreadable = 0;
        while (($line = fgets($handle)) !== false) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $event = self::decodeLine($line);
            if ($event === null) {
                ++$unreadable;
            } else {
                $streams[$event->streamId][] = $event;
            }
        }

        foreach ($streams as &$events) {
            usort($events, static fn (Event $a, Event $b): int => $a->seq <=> $b->seq);
        }

        return ['streams' => $streams, 'unreadable' => $unreadable];
    }

    /** A bad JSON value, an invalid field or an unparseable date makes just this line unreadable. */
    private static function decodeLine(string $line): ?Event
    {
        try {
            $row = json_decode($line, true, 512, \JSON_THROW_ON_ERROR);
            if (!\is_array($row) || !isset($row['stream_id'], $row['type'], $row['payload'], $row['seq'])
                || !\is_string($row['stream_id']) || !\is_string($row['type'])
                || !\is_array($row['payload']) || !\is_int($row['seq'])
                || (isset($row['recorded_at']) && !\is_string($row['recorded_at']))
            ) {
                return null;
            }

            return Event::fromArray($row);
        } catch (\Throwable) {
            return null;
        }
    }
}
