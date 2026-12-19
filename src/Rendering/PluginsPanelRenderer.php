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
use Milpa\Admin\HouseCli;
use Milpa\Admin\I18n\Catalog;
use Milpa\Live\Support\Html;
use Milpa\Live\ValueObjects\StateSnapshot;

/**
 * Render the installed plugins and the capability offers from a single snapshot.
 * The policy decision travels in that snapshot. The panel never grants the operation.
 *
 * @internal
 */
final readonly class PluginsPanelRenderer
{
    /** Use the same locale and panel route as the enclosing section. */
    public function __construct(private Catalog $catalog, private AdminSettings $settings)
    {
    }

    /** The section body. The enclosing renderer owns the transport envelope. */
    public function render(StateSnapshot $state): string
    {
        $data = $state->data;
        $plugins = PanelHtml::rows($data['plugins'] ?? null);

        return implode("\n", array_filter([
            '<h2 class="mui-h2">' . Html::escape($this->catalog->tr('plugins.heading')) . '</h2>',
            ($data['registry'] ?? false) === true ? '' : PanelHtml::notice($this->catalog->tr('plugins.no_registry')),
            $plugins === [] ? PanelHtml::notice($this->catalog->tr('plugins.empty')) : PanelHtml::table(
                $this->catalog,
                ['col.name', 'col.version', 'col.type', 'col.enabled', 'col.source', 'col.class'],
                array_map($this->plugin(...), $plugins),
            ),
            '<h3 class="mui-h3">' . Html::escape($this->catalog->tr('plugins.capabilities')) . '</h3>',
            $this->capabilities($data['capabilities'] ?? null, ($data['installable'] ?? null) === true),
        ]));
    }

    /** @param array<string, mixed> $row */
    private function plugin(array $row): string
    {
        $enabled = ($row['enabled'] ?? false) === true;

        return '<tr>'
            . '<td>' . Html::escape((string) ($row['name'] ?? '')) . '</td>'
            . '<td>' . Html::escape((string) ($row['version'] ?? '')) . '</td>'
            . '<td>' . Html::escape((string) ($row['type'] ?? '')) . '</td>'
            . '<td><span class="mui-badge ' . ($enabled ? 'mui-badge--success' : 'mui-badge--warning') . '">'
            . Html::escape($this->catalog->tr($enabled ? 'on' : 'off')) . '</span></td>'
            . '<td>' . Html::escape((string) ($row['source'] ?? '')) . '</td>'
            . '<td><code>' . Html::escape((string) ($row['class'] ?? $this->catalog->tr('none'))) . '</code></td>'
            . '</tr>';
    }

    private function capabilities(mixed $catalogue, bool $installable): string
    {
        if (!\is_array($catalogue)) {
            return PanelHtml::notice($this->catalog->tr('plugins.no_capabilities'));
        }

        return implode("\n", array_filter([
            PanelHtml::notice($this->catalog->tr('capabilities.consequence')),
            '<p class="admin-capabilities__form"><kbd class="mui-kbd">' . Html::escape(HouseCli::reached($this->catalog->tr('capabilities.command_form'))) . '</kbd></p>',
            $installable ? '' : PanelHtml::notice($this->catalog->tr('capabilities.needs_judge')),
            $this->capabilityTable(PanelHtml::rows($catalogue['available'] ?? null), PanelHtml::rows($catalogue['installed'] ?? null), $installable),
            $installable ? PluginsPanelScript::enabler($this->settings->route) : '',
        ]));
    }

    /**
     * Equipping the house: one table, the act in a fixed column, the command factored out.
     *
     * This was a bullet list with the CLI command wedged between the title and the button, so every
     * button landed on a different x — the commands are 45 characters and no two are the same length.
     * It read as a debug dump on the screen where a person decides what their house becomes.
     *
     * ── WHY A TABLE AND NOT CARDS ───────────────────────────────────────────────────────────────
     *
     * Because there is nothing to put on a card. Each capability has an id, a package, ONE sentence,
     * and sometimes a list of unlocks. No icon, no version, no author, no screenshot. A card grid of
     * one-sentence items is padding pretending to be design, and the panel already speaks table —
     * the plugins table sits directly above this one.
     *
     * ── THE WORDS ARE THE ONES A NEWCOMER ALREADY OWNS ──────────────────────────────────────────
     *
     * `Available` and `Installed`, not `held` or `standing` or `in this house`. Somebody twenty
     * minutes into this framework does not yet own the house vocabulary, and this is the screen where
     * they decide what to install — the worst possible place to spend their vocabulary budget.
     *
     * And the consequence is named as a FILE: installing rewrites `config/plugins.php`, which is what
     * they will see in `git status` tomorrow. Every abstract phrasing of "code will run inside your
     * app" is weaker than naming the line that changes.
     *
     * @param list<array<string, mixed>> $available
     * @param list<array<string, mixed>> $installed
     */
    private function capabilityTable(array $available, array $installed, bool $installable = true): string
    {
        return '<div class="mui-table-wrap"><table class="mui-table admin-capabilities">'
            . '<thead><tr>'
            . '<th scope="col">' . Html::escape($this->catalog->tr('capabilities.col.name')) . '</th>'
            . '<th scope="col">' . Html::escape($this->catalog->tr('capabilities.col.what')) . '</th>'
            . '<th scope="col" class="admin-capabilities__act">' . Html::escape($this->catalog->tr('capabilities.col.act')) . '</th>'
            . '</tr></thead>'
            . $this->capabilityGroup('available', $available, $installable)
            . $this->capabilityGroup('installed', $installed, false)
            . '</table></div>';
    }

    /** @param list<array<string, mixed>> $items */
    private function capabilityGroup(string $group, array $items, bool $installable): string
    {
        return '<tbody data-state="' . $group . '"><tr class="admin-capabilities__group"><th scope="rowgroup" colspan="3">'
            . '<span>' . Html::escape($this->catalog->tr('capabilities.' . $group)) . '</span>'
            . '<span class="admin-capabilities__count">' . \count($items) . '</span>'
            . '<span class="admin-capabilities__note">' . Html::escape($this->catalog->tr('capabilities.' . $group . '_note')) . '</span>'
            . '</th></tr>'
            . implode('', array_map(fn (array $item): string => $this->capabilityRow($item, $group === 'installed', $installable), $items))
            . '</tbody>';
    }

    /** @param array<string, mixed> $item */
    private function capabilityRow(array $item, bool $installed, bool $installable): string
    {
        $key = (string) ($item[$installed ? 'id' : 'package'] ?? $item['package'] ?? '');
        $unlocks = array_values(array_filter(PanelHtml::strings($item['unlocks'] ?? null), static fn (string $item): bool => $item !== ''));

        return '<tr data-capability="' . Html::escape($key) . '">'
            . '<td><code class="admin-capabilities__name">' . Html::escape($key) . '</code></td>'
            . '<td class="admin-capabilities__what">' . Html::escape((string) ($item['title'] ?? ''))
            . ($unlocks === [] ? '' : '<span class="admin-capabilities__unlocks">' . Html::escape($this->catalog->join($unlocks)) . '</span>')
            . '</td>'
            . '<td class="admin-capabilities__act">' . $this->act($key, (string) ($item['command'] ?? ''), $installed, $installable) . '</td>'
            . '</tr>';
    }

    /** Only an available capability on a house with an HTTP policy gets an enable button. */
    private function act(string $key, string $command, bool $installed, bool $installable): string
    {
        return match (true) {
            $key === '' => '',
            $installed => '<span class="admin-capabilities__done">' . Html::escape($this->catalog->tr('capabilities.done')) . '</span>',
            $installable => '<button type="button" class="mui-btn mui-btn--sm admin-enable" data-capability="' . Html::escape($key) . '"'
                . ($command !== '' ? ' data-command="' . Html::escape($command) . '"' : '') . '>'
                . Html::escape($this->catalog->tr('capabilities.install', $key)) . '</button>'
                . '<span class="admin-enable-said" hidden></span>',
            default => '<span class="admin-capabilities__from-terminal">' . Html::escape($this->catalog->tr('capabilities.from_terminal')) . '</span>',
        };
    }
}
