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
 * Shared rendering primitives. Text crosses the HTML boundary here. Only the table's
 * already-rendered body rows come from the caller as markup.
 *
 * @internal
 */
final class PanelHtml
{
    /**
     * Keep only rows that can supply named fields.
     *
     * @return list<array<string, mixed>>
     */
    public static function rows(mixed $items): array
    {
        return \is_array($items) ? array_values(array_filter($items, 'is_array')) : [];
    }

    /**
     * Discard non-text members before joining labels or rendering code.
     *
     * @return list<string>
     */
    public static function strings(mixed $items): array
    {
        return \is_array($items) ? array_values(array_filter($items, 'is_string')) : [];
    }

    /** An escaped message in a panel notice. */
    public static function notice(string $text, string $tone = 'info'): string
    {
        return '<p class="mui-alert mui-alert--' . Html::escape($tone) . ' admin-notice">' . Html::escape($text) . '</p>';
    }

    /** Make a named, horizontally scrollable table reachable with the keyboard. */
    public static function tableWrap(string $label): string
    {
        return '<div class="mui-table-wrap"' . ($label === '' ? '' : ' role="region" tabindex="0" aria-label="' . Html::escape($label) . '"') . '>';
    }

    /**
     * Attach localized column headings to rendered body rows.
     *
     * @param list<string> $columns Translation keys
     * @param list<string> $rows    Rendered table rows
     */
    public static function table(Catalog $catalog, array $columns, array $rows, string $label = ''): string
    {
        return self::tableWrap($label) . '<table class="mui-table"><thead><tr>'
            . implode('', array_map(static fn (string $key): string => '<th scope="col">' . Html::escape($catalog->tr($key)) . '</th>', $columns))
            . '</tr></thead><tbody>' . implode('', $rows) . '</tbody></table></div>';
    }
}
