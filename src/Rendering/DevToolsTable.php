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

namespace Milpa\Admin\Rendering;

use Milpa\Admin\I18n\Catalog;
use Milpa\Live\Support\Html;

/**
 * Present the projected Dev tools stream, including unrecognised event names and flags.
 * The session header and evidence ledger share the same treatment of missing timestamps.
 *
 * @internal
 */
final readonly class DevToolsTable
{
    public function __construct(private Catalog $catalog)
    {
    }

    /**
     * Render the ordered, already projected timeline of one session.
     *
     * @param array<string, mixed> $data
     */
    public function timeline(array $data): string
    {
        $events = PanelHtml::rows($data['events'] ?? null);
        if ($events === []) {
            return PanelHtml::notice($this->catalog->tr('devtools.timeline.empty'));
        }

        $cells = [];
        foreach ($events as $event) {
            $cells[] = '<tr>'
                . '<td>' . self::time($this->catalog, $event['when'] ?? null) . '</td>'
                . '<td>' . $this->eventLabel((string) ($event['kind'] ?? '')) . $this->flags($event['flags'] ?? null) . '</td>'
                . '<td>' . Html::escape((string) ($event['detail'] ?? '')) . '</td>'
                . '</tr>';
        }

        return PanelHtml::table($this->catalog, ['col.time', 'col.event', 'col.detail'], $cells);
    }

    /** A timeline event's label — the catalog's when it knows the kind, the kind itself otherwise. */
    private function eventLabel(string $kind): string
    {
        $key = 'devtools.event.' . $kind;

        return Html::escape($this->catalog->has($key) ? $this->catalog->tr($key) : $kind);
    }

    /** The flags of a timeline event as badges: `failed` and `unverified` red, `mutating` amber, `verified` green, anything else plain. */
    private function flags(mixed $flags): string
    {
        $html = '';
        foreach (\is_array($flags) ? array_filter($flags, 'is_string') : [] as $flag) {
            $class = match ($flag) {
                'failed', 'unverified' => ' mui-badge--danger',
                'mutating' => ' mui-badge--warning',
                'verified' => ' mui-badge--success',
                default => '',
            };
            $key = 'devtools.flag.' . $flag;
            $html .= ' <span class="mui-badge' . $class . '">' . Html::escape($this->catalog->has($key) ? $this->catalog->tr($key) : $flag) . '</span>';
        }

        return $html;
    }

    /** An instant as `<time>`, or the none glyph for a record that predates the field. */
    public static function time(Catalog $catalog, mixed $when): string
    {
        if (!\is_string($when) || $when === '') {
            return Html::escape($catalog->tr('none'));
        }

        return '<time datetime="' . Html::escape($when) . '">' . Html::escape($when) . '</time>';
    }
}
