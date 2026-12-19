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
 * One shared lock covers a single pass. Blank lines carry no fact, malformed lines count once, and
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
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new \RuntimeException(\sprintf('Unable to open event store file: %s', $path));
        }

        try {
            if (!flock($handle, LOCK_SH)) {
                throw new \RuntimeException(\sprintf('Unable to lock event store file: %s', $path));
            }

            return self::streams($handle, $only);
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
    private static function streams($handle, ?string $only): array
    {
        $streams = [];
        $unreadable = 0;
        $codec = class_exists(DeltaCodec::class) ? new DeltaCodec(['session.model_called' => ['messages', 'window']]) : null;
        while (($line = fgets($handle)) !== false) {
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
     * Verify the complete row before dropping model input. The codec forgets its bases after a
     * corrupt event, so each dependent delta is unreadable until a fresh literal arrives. Never
     * retry a rejected envelope as legacy JSON, even if both reserved fields look empty.
     */
    private static function decodeLine(string $line, ?DeltaCodec $codec): ?Event
    {
        try {
            $row = self::logicalRow($line, $codec);
            if ($row === null || !isset($row['stream_id'], $row['type'], $row['payload'], $row['seq'])
                || !\is_string($row['stream_id']) || !\is_string($row['type'])
                || !\is_array($row['payload']) || !\is_int($row['seq'])
                || (isset($row['recorded_at']) && !\is_string($row['recorded_at']))
            ) {
                return null;
            }

            return self::forView($row);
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
        if (!\is_array($row) || \array_key_exists('v', $row) || \array_key_exists('codec', $row)) {
            return null;
        }

        return $row;
    }

    /**
     * The reducer and the projector ignore model input. Preserve the event itself for counts, order,
     * dates and adjacency. Only the file view drops the body. No stored or injected event is changed.
     *
     * @param array{stream_id: string, type: string, payload: array<string, mixed>, seq: int, recorded_at?: ?string} $row
     */
    private static function forView(array $row): Event
    {
        if ($row['type'] === 'session.model_called') {
            $row['payload'] = [];
        }

        return Event::fromArray($row);
    }
}
