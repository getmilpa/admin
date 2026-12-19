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

use Milpa\Agent\SessionProjector;
use Milpa\EventStore\Event;

/**
 * A row always uses the agent's projection when one exists. The bounded list of additional
 * audit facts is owned by DevToolsSource. Other unprojected events leave no row.
 *
 * @internal
 *
 * @phpstan-type Progress 'session.trial_run_recorded'|'session.trial_promoted'|'session.trial_discarded'|'session.sequence_paused'|'session.sequence_resumed'
 * @phpstan-type Detail array{kind: string, detail: string, flags?: list<string>}
 */
final class DevToolsTimeline
{
    /** Maximum characters of a plan, message or debt context shown in one row. */
    private const DETAIL_CHARS = 160;

    /**
     * Keep the stream position and recorded time even when a projection changes the displayed kind.
     *
     * @return array{seq: int, when: ?string, flags: list<string>, kind: string, detail: string}|null
     */
    public static function row(SessionProjector $projector, Event $event): ?array
    {
        $painted = $projector->project($event);
        if ($painted === null && !\in_array($event->type, DevToolsSource::AUDIT_EVENTS, true)) {
            return null;
        }

        return [
            'seq' => $event->seq,
            'when' => self::when($event),
            'flags' => [],
            ...($painted === null ? self::audit($event->type, $event->payload) : self::flatten($painted)),
        ];
    }

    /**
     * Only named audit events reach this fallback. A missing identity or timestamp stays absent.
     *
     * @param value-of<DevToolsSource::AUDIT_EVENTS> $type
     * @param array<string, mixed>                   $payload
     *
     * @return Detail
     */
    private static function audit(string $type, array $payload): array
    {
        return match ($type) {
            'session.started' => [
                'kind' => 'opened',
                'detail' => self::field($payload, 'goal'),
                'flags' => array_values(array_filter([self::field($payload, 'mode')], static fn (string $mode): bool => $mode !== '')),
            ],
            DevToolsSource::DEBT_EVENT => ['kind' => 'debt', 'detail' => self::debtDetail($payload)],
            DevToolsSource::CLOSURE_EVENT => [
                'kind' => 'closure',
                'detail' => implode('; ', self::strings($payload['reasons'] ?? null)),
                'flags' => [($payload['verified'] ?? false) === true ? 'verified' : 'unverified'],
            ],
            'session.operation_executed' => self::operationDetail($payload),
            default => self::progress($type, $payload),
        };
    }

    /**
     * Trial and sequence facts carry their own workspace or sequence identity.
     *
     * @param Progress             $type
     * @param array<string, mixed> $payload
     *
     * @return Detail
     */
    private static function progress(string $type, array $payload): array
    {
        $workspace = self::field($payload, 'workspace');
        $sequence = self::field($payload, 'sequenceId');

        return match ($type) {
            'session.trial_run_recorded' => [
                'kind' => 'trial',
                'detail' => self::dots([
                    self::field($payload, 'operation'),
                    self::optional(self::field($payload, 'exit'), 'exit '),
                    $workspace,
                ]),
            ],
            'session.trial_promoted' => [
                'kind' => 'trial-promoted',
                'detail' => self::dots([$workspace, implode(', ', self::strings($payload['paths'] ?? null))]),
            ],
            'session.trial_discarded' => ['kind' => 'trial-discarded', 'detail' => $workspace],
            'session.sequence_paused' => [
                'kind' => 'sequence-paused',
                'detail' => self::dots([
                    $sequence,
                    \is_int($payload['nextIndex'] ?? null) ? $payload['nextIndex'] . '/' . \count(self::part($payload, 'steps')) : '',
                ]),
            ],
            'session.sequence_resumed' => ['kind' => 'sequence-resumed', 'detail' => $sequence],
        };
    }

    /**
     * Execution and authorization may have different principals. Only the executor's observation
     * can supply the verification flag.
     *
     * @param array<string, mixed> $payload
     *
     * @return Detail
     */
    private static function operationDetail(array $payload): array
    {
        $executed = self::part($payload, 'executed_by');

        return [
            'kind' => 'operation',
            'detail' => self::dots([
                self::field($payload, 'operation'),
                self::identity($executed, 'source') . '/' . self::identity(self::part($payload, 'authorized_by'), 'provenance'),
                self::field($payload, 'arguments_digest'),
            ]),
            'flags' => ($executed['verified'] ?? false) === true ? ['verified'] : [],
        ];
    }

    /** @param array<string, mixed> $who */
    private static function identity(array $who, string $source): string
    {
        $principal = self::field($who, 'principal');

        return ($principal !== '' ? $principal : '—') . self::optional(self::field($who, $source), '@');
    }

    /**
     * Read only the part used by this projection. A new kind keeps its name and activity detail.
     *
     * @param array<string, mixed> $painted
     *
     * @return Detail
     */
    private static function flatten(array $painted): array
    {
        $kind = self::field($painted, 'kind');

        return match ($kind) {
            'card', 'evidence' => self::card($kind, self::part($painted, 'card')),
            'open-work', 'transferred', 'ended', 'waiting' => [
                'kind' => $kind,
                'detail' => self::ending($kind, self::part($painted, 'ended')),
            ],
            'plan', 'answered', 'message' => [
                'kind' => $kind,
                'detail' => self::message($kind, self::part($painted, $kind)),
            ],
            default => self::activity($kind, self::part($painted, 'activity')),
        };
    }

    /**
     * Evidence identifies its card. A card move also reports a missing verification.
     *
     * @param array<string, mixed> $card
     *
     * @return Detail
     */
    private static function card(string $kind, array $card): array
    {
        if ($kind === 'evidence') {
            return [
                'kind' => $kind,
                'detail' => trim(self::field($card, 'evidenceKind') . ' ' . self::field($card, 'reference')
                    . self::optional(self::field($card, 'todo'), ' · todo ')),
            ];
        }
        $move = self::optional(self::field($card, 'from'), '', ' → ') . self::field($card, 'to');
        $label = trim(self::field($card, 'id') . ': ' . self::clip(self::field($card, 'text')), ': ');

        return [
            'kind' => $kind,
            'detail' => $label . ' [' . $move . ']',
            'flags' => ($card['evidenced'] ?? null) === false ? ['unverified'] : [],
        ];
    }

    /**
     * @param 'open-work'|'transferred'|'ended'|'waiting' $kind
     * @param array<string, mixed>                        $ended
     */
    private static function ending(string $kind, array $ended): string
    {
        return match ($kind) {
            'open-work' => (string) \count(self::part($ended, 'todos')),
            'transferred' => '→ ' . self::field($ended, 'to') . ' (' . \count(self::part($ended, 'todos')) . ')',
            'ended' => self::field($ended, 'because'),
            'waiting' => self::field($ended, 'question'),
        };
    }

    /**
     * @param 'plan'|'message'|'answered' $kind
     * @param array<string, mixed>        $message
     */
    private static function message(string $kind, array $message): string
    {
        return match ($kind) {
            'plan' => 'v' . self::field($message, 'version') . ': ' . self::clip(self::field($message, 'text')),
            'message' => self::field($message, 'from') . ': ' . self::clip(self::field($message, 'content')),
            'answered' => self::field($message, 'answer') . self::optional(self::field(self::part($message, 'by'), 'id'), ' — '),
        };
    }

    /**
     * Activity uses the projected state as its kind. A removed option can explain why it was lost.
     *
     * @param array<string, mixed> $activity
     *
     * @return Detail
     */
    private static function activity(string $kind, array $activity): array
    {
        $detail = self::field($activity, 'detail');
        if ($kind === 'option-removed') {
            $detail .= self::optional(self::field($activity, 'why'), ' (', ')');
        }
        if ($kind !== 'activity') {
            return ['kind' => $kind, 'detail' => $detail];
        }

        return [
            'kind' => self::field($activity, 'state'),
            'detail' => $detail,
            'flags' => [
                ...(($activity['mutating'] ?? false) === true ? ['mutating'] : []),
                ...(($activity['ok'] ?? true) === false ? ['failed'] : []),
            ],
        ];
    }

    /** Surround a present field only. The string zero is a real value. */
    private static function optional(string $value, string $before, string $after = ''): string
    {
        return $value === '' ? '' : $before . $value . $after;
    }

    /**
     * Ignore malformed nested values without converting them to strings.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function part(array $row, string $key): array
    {
        return \is_array($row[$key] ?? null) ? $row[$key] : [];
    }

    /**
     * Display a string or an integer as recorded. A missing or non-scalar field stays blank.
     *
     * @param array<string, mixed> $row
     */
    public static function field(array $row, string $key): string
    {
        $value = $row[$key] ?? null;

        return \is_string($value) ? $value : (\is_int($value) ? (string) $value : '');
    }

    /**
     * A debt signal's row detail: the kind, then its bounded context as `field=value` pairs.
     *
     * @param array<string, mixed> $payload
     */
    private static function debtDetail(array $payload): string
    {
        $pairs = [];
        foreach (self::strings($payload['context'] ?? null) as $field => $value) {
            $pairs[] = $field . '=' . $value;
        }
        $kind = self::field($payload, 'signal');

        return $pairs === [] ? $kind : $kind . ' — ' . self::clip(implode(', ', $pairs));
    }

    /** The instant an event was recorded, ISO-8601 in UTC — null for a record that predates the field. */
    public static function when(?Event $event): ?string
    {
        return $event?->recordedAt?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    /**
     * The string entries of a value, keys kept — anything that is not an array of strings is nothing.
     *
     * @return array<int|string, string>
     */
    private static function strings(mixed $value): array
    {
        return \is_array($value) ? array_filter($value, 'is_string') : [];
    }

    /**
     * The non-empty parts joined with a middle dot — no dangling separator when a part is missing.
     *
     * @param list<string> $parts
     */
    private static function dots(array $parts): string
    {
        return implode(' · ', array_filter($parts, static fn (string $part): bool => $part !== ''));
    }

    /** The text cut to {@see self::DETAIL_CHARS} code points with an ellipsis — whole characters, no mbstring. */
    private static function clip(string $text): string
    {
        return preg_match('/^(.{' . (self::DETAIL_CHARS - 1) . '}).+/us', $text, $head) === 1 ? $head[1] . '…' : $text;
    }
}
