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

use Milpa\Admin\AdminSettings;
use Milpa\Runtime\Stack\StackReader;
use Milpa\Admin\I18n\Catalog;
use Milpa\Runtime\Stack\ResolvedEnv;
use Milpa\Live\Support\Html;
use Milpa\Live\ValueObjects\StateSnapshot;

/**
 * Render service state, connection details and the compose download for the declared stack.
 *
 * @internal
 */
final readonly class StackPanelRenderer
{
    public function __construct(private Catalog $catalog, private AdminSettings $settings)
    {
    }

    /** Render the section body without the state envelope. */
    public function render(StateSnapshot $state): string
    {
        $services = $state->data['services'] ?? [];

        return implode("\n", array_filter([
            '<h2 class="mui-h2">' . Html::escape($this->catalog->tr('stack.heading')) . '</h2>',
            '<p class="admin-stack__actions"><a class="mui-btn mui-btn--ghost" href="' . Html::escape($this->settings->composeUrl()) . '">'
                . Html::escape($this->catalog->tr('stack.download')) . '</a></p>',
            ($state->data['kernel'] ?? false) === true ? '' : PanelHtml::notice($this->catalog->tr('stack.no_kernel')),
            !\is_array($services) || $services === [] ? PanelHtml::notice($this->catalog->tr('stack.empty'))
                : implode("\n", array_map($this->service(...), PanelHtml::rows($services))),
        ]));
    }

    /**
     * One service panel: the header with the name, the state badge and the probe; the body with the
     * declaration, the env table, the compose fragment — and, when another plugin declared the same name,
     * a danger badge and a notice naming the others.
     *
     * @param array<mixed> $row
     */
    private function service(array $row): string
    {
        $state = (string) ($row['state'] ?? 'unknown');
        $badge = match ($state) {
            'up' => 'mui-badge mui-badge--success',
            'down' => 'mui-badge mui-badge--warning',
            StackReader::CONFLICT, StackReader::OCCUPIED => 'mui-badge mui-badge--danger',
            default => 'mui-badge',
        };
        $stateKey = $badge === 'mui-badge' ? 'stack.state.unknown' : 'stack.state.' . $state;
        $probe = \is_int($row['probePort'] ?? null)
            ? $this->catalog->tr('stack.probe', (string) ($row['probeHost'] ?? ''), (string) $row['probePort'])
            : $this->catalog->tr('stack.no_probe');
        $summary = (string) ($row['summary'] ?? '');
        $name = (string) ($row['name'] ?? '');
        $env = PanelHtml::rows($row['env'] ?? null);

        return implode("\n", array_filter([
            '<article class="mui-card admin-panel admin-stack__service">',
            PanelHtml::header(Html::escape($name)
                . ' <span class="' . $badge . '">' . Html::escape($this->catalog->tr($stateKey)) . '</span>'
                . ' <small class="admin-stack__probe">' . Html::escape($probe) . '</small>'),
            '<div class="mui-card__body admin-panel__body">',
            $this->serviceNotice($state, $name, $row),
            $summary === '' ? '' : '<p class="admin-stack__summary">' . Html::escape($summary) . '</p>',
            $state !== 'down' ? '' : '<p class="admin-stack__bring-up">' . Html::escape($this->catalog->tr('stack.bring_up'))
                . ' <kbd class="mui-kbd">' . Html::escape('docker compose up -d ' . $name) . '</kbd></p>',
            '<dl class="admin-stack__facts">'
                . '<dt>' . Html::escape($this->catalog->tr('col.image')) . '</dt><dd><code>' . Html::escape((string) ($row['image'] ?? '')) . '</code></dd>'
                . implode('', array_map(fn (string $key): string => '<dt>' . Html::escape($this->catalog->tr('col.' . $key))
                    . '</dt><dd>' . PanelHtml::codes($this->catalog, $row[$key] ?? null) . '</dd>', ['ports', 'volumes', 'command']))
                . '</dl>',
            '<h4 class="mui-h4">' . Html::escape($this->catalog->tr('col.env')) . '</h4>',
            $env === [] ? PanelHtml::notice($this->catalog->tr('none'))
                : PanelHtml::table($this->catalog, ['col.name', 'col.source', 'col.value'], array_map($this->envRow(...), $env)),
            '<p class="admin-stack__declared">' . Html::escape($this->catalog->tr('stack.declared_by', (string) ($row['plugin'] ?? ''))) . '</p>',
            '<h4 class="mui-h4">' . Html::escape($this->catalog->tr('stack.compose')) . '</h4>',
            '<pre class="admin-compose"><code>' . Html::escape((string) ($row['compose'] ?? '')) . '</code></pre>',
            '</div></article>',
        ]));
    }

    /** @param array<mixed> $row */
    private function serviceNotice(string $state, string $name, array $row): string
    {
        return match ($state) {
            StackReader::CONFLICT => PanelHtml::notice($this->catalog->tr(
                'stack.conflict',
                $name,
                $this->catalog->join(PanelHtml::strings($row['conflictsWith'] ?? null)),
            ), 'danger'),
            StackReader::OCCUPIED => PanelHtml::notice($this->catalog->tr(
                'stack.occupied',
                (string) ($row['probePort'] ?? ''),
                $name,
                \is_int($row['answered'] ?? null) ? 'HTTP ' . $row['answered'] : $this->catalog->tr('stack.no_http'),
            ), 'danger'),
            default => '',
        };
    }

    /**
     * @param array<mixed> $var
     */
    private function envRow(array $var): string
    {
        $source = (string) ($var['source'] ?? ResolvedEnv::UNSET);
        $configKey = $var['configKey'] ?? null;
        $sourceKey = \in_array($source, [ResolvedEnv::LITERAL, ResolvedEnv::CONFIG, ResolvedEnv::SECRET], true)
            ? 'stack.source.' . $source
            : 'stack.source.unset';
        $sourceHtml = Html::escape($this->catalog->tr($sourceKey))
            . (\is_string($configKey) && $configKey !== '' ? ' <code>' . Html::escape($configKey) . '</code>' : '');
        $valueHtml = match ($source) {
            ResolvedEnv::SECRET => '<span class="admin-stack__secret">' . Html::escape($this->catalog->tr('stack.secret')) . '</span>',
            ResolvedEnv::UNSET => '<em>' . Html::escape($this->catalog->tr('stack.unset')) . '</em>',
            default => '<code>' . Html::escape((string) ($var['display'] ?? '')) . '</code>',
        };

        return '<tr>'
            . '<td><code>' . Html::escape((string) ($var['name'] ?? '')) . '</code></td>'
            . '<td>' . $sourceHtml . '</td>'
            . '<td>' . $valueHtml . '</td>'
            . '</tr>';
    }
}
