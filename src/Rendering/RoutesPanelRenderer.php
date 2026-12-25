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
use Milpa\Live\ValueObjects\StateSnapshot;

/**
 * Render the route inventory and its middleware in registration order.
 *
 * @internal
 */
final readonly class RoutesPanelRenderer
{
    public function __construct(private Catalog $catalog)
    {
    }

    /** Render the section body without the state envelope. */
    public function render(StateSnapshot $state): string
    {
        $rows = $state->data['routes'] ?? [];

        return implode("\n", array_filter([
            '<h2 class="mui-h2">' . Html::escape($this->catalog->tr('routes.heading')) . '</h2>',
            ($state->data['kernel'] ?? false) === true ? '' : PanelHtml::notice($this->catalog->tr('routes.no_kernel')),
            !\is_array($rows) || $rows === [] ? PanelHtml::notice($this->catalog->tr('routes.empty'))
                : PanelHtml::table(
                    $this->catalog,
                    ['col.method', 'col.path', 'col.route', 'col.handler', 'col.middleware', 'col.plugin'],
                    array_map($this->routeRow(...), PanelHtml::rows($rows))
                ),
        ]));
    }

    /** @param array<string, mixed> $row */
    private function routeRow(array $row): string
    {
        $middleware = \is_array($row['middleware'] ?? null) ? array_map('strval', $row['middleware']) : [];

        return '<tr>'
            . '<td><code>' . Html::escape((string) ($row['method'] ?? '')) . '</code></td>'
            . '<td><code>' . Html::escape((string) ($row['path'] ?? '')) . '</code></td>'
            . '<td>' . Html::escape((string) ($row['name'] ?? '')) . '</td>'
            . '<td><code>' . Html::escape((string) ($row['handler'] ?? '')) . '</code></td>'
            . '<td>' . ($middleware === [] ? Html::escape($this->catalog->tr('none')) : '<code>' . Html::escape(implode(', ', $middleware)) . '</code>') . '</td>'
            . '<td>' . Html::escape((string) ($row['plugin'] ?? '')) . '</td>'
            . '</tr>';
    }
}
