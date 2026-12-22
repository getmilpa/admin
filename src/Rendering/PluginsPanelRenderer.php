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
use Milpa\Admin\Data\CapabilityFilters;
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
                $this->catalog->tr('plugins.heading'),
            ),
            (new PluginOperationsRenderer($this->catalog))->render($plugins),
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

    /** The GET form remains usable when the browser cannot execute inline scripts. */
    private function capabilities(mixed $catalogue, bool $installable): string
    {
        if (!\is_array($catalogue)) {
            return PanelHtml::notice($this->catalog->tr('plugins.no_capabilities'));
        }

        $data = isset($catalogue['filters']['status'], $catalogue['choices']['status'], $catalogue['counts'])
            ? $catalogue
            : CapabilityFilters::apply($catalogue, $catalogue['filters'] ?? null);
        $empty = $data['available'] === [] && $data['installed'] === [];

        return implode("\n", array_filter([
            '<div class="admin-marketplace" data-marketplace>',
            $this->status($data),
            $this->graduationCounts($data['counts']),
            PanelHtml::notice($this->catalog->tr('capabilities.consequence')),
            '<p class="admin-capabilities__form"><kbd class="mui-kbd">' . Html::escape(HouseCli::reached($this->catalog->tr('capabilities.command_form'))) . '</kbd></p>',
            $installable ? '' : PanelHtml::notice($this->catalog->tr('capabilities.needs_judge')),
            $this->filters($data['filters'], $data['choices']),
            '<p role="status" data-empty' . ($empty ? '' : ' hidden') . '>' . $this->label('empty') . '</p>',
            $this->capabilityTable($data['available'], $data['installed'], $installable),
            $installable ? $this->confirmation() : '',
            '</div>',
            PluginsPanelScript::filters(),
            $installable ? PluginsPanelScript::enabler() : '',
        ]));
    }

    /**
     * Keep this summary separate from the changing number of matches in each group.
     *
     * @param array{total: int, current: int, ahead: int, ungraduated: int} $counts
     */
    private function graduationCounts(array $counts): string
    {
        $total = (string) $counts['total'];
        $history = (string) ($counts['current'] + $counts['ahead']);

        return '<p class="admin-marketplace__kpi" data-graduation-counts>'
            . $this->label('kpi', (string) $counts['current'], $total, $history, $total) . '</p>';
    }

    /** Localized text always leaves this method escaped. */
    private function label(string $key, string ...$args): string
    {
        return Html::escape($this->catalog->tr('capabilities.' . $key, ...$args));
    }

    /**
     * A snapshot can be complete without being verified. Show the reason for a
     * fallback verbatim, so the operator sees the same code as the CLI.
     *
     * @param array<string, mixed> $data
     */
    private function status(array $data): string
    {
        $text = array_filter($data, 'is_string');
        $date = Html::escape($text['derived_at'] ?? '');
        $reason = Html::escape($text['fallback_reason'] ?? '');
        $grow = Html::escape($text['grow'] ?? '');
        $state = $this->trust($data, $text);
        $tone = $state === 'verified' ? 'success' : 'warning';

        return '<div class="mui-alert mui-alert--' . $tone . ' admin-marketplace__status" data-trust="' . $state . '">'
            . '<strong>' . $this->label($state, $text['key_id'] ?? '') . '</strong>'
            . ($date === '' ? '' : '<span>' . $this->label('as_of') . ' <time datetime="' . $date . '">' . $date . '</time>'
                . $this->age($data['age_seconds'] ?? null) . '</span>')
            . ($reason === '' ? '' : '<span>' . $this->label('reason') . ' <code>' . $reason . '</code></span>')
            . ($grow === '' ? '' : '<kbd class="mui-kbd">' . $grow . '</kbd>')
            . '</div>';
    }

    /** Use the age observed by the runtime, even when the client clock is wrong. */
    private function age(mixed $seconds): string
    {
        if (!\is_int($seconds) || $seconds < 0) {
            return '';
        }

        return ' · ' . $this->label('age', match (true) {
            $seconds < 60 => $seconds . ' s',
            $seconds < 3600 => intdiv($seconds, 60) . ' min',
            $seconds < 86400 => intdiv($seconds, 3600) . ' h',
            default => intdiv($seconds, 86400) . ' d',
        });
    }

    /**
     * @param array<string, mixed>  $data
     * @param array<string, string> $text
     */
    private function trust(array $data, array $text): string
    {
        if (($data['complete'] ?? false) !== true) {
            return 'offline';
        }
        if (($data['verified'] ?? false) === true && self::hasSigner($data['signature'] ?? null, $text)) {
            return 'verified';
        }

        $text += ['fallback_reason' => '', 'index_source' => ''];

        return match (true) {
            $text['fallback_reason'] === 'unsigned' => 'local',
            $text['index_source'] === 'https://packagist.org/packages/list.json?type=milpa-capability' => 'packagist',
            default => 'unverified',
        };
    }

    /** @param array<string, string> $text */
    private static function hasSigner(mixed $signature, array $text): bool
    {
        return \is_array($signature) && \count($signature) === 3
            && isset($signature['alg'], $signature['keyId'], $signature['value'], $text['derived_at'], $text['key_id'])
            && $signature['alg'] === 'ed25519' && $signature['keyId'] === $text['key_id']
            && \is_string($signature['value']) && $signature['value'] !== ''
            && $text['derived_at'] !== '' && $text['key_id'] !== '';
    }

    /**
     * @param array<string, string>       $filters
     * @param array<string, list<string>> $choices
     */
    private function filters(array $filters, array $choices): string
    {
        $lang = $this->catalog->locale();

        return '<form class="admin-marketplace__filters" method="get" role="search" data-filters>'
            . '<input type="hidden" name="lang" value="' . Html::escape($lang) . '">'
            . '<label>' . $this->label('search') . '<input class="mui-input mui-input--sm" type="search" name="q" value="' . Html::escape($filters['q']) . '"></label>'
            . $this->select('kind', $choices['kind'], $filters['kind'])
            . $this->select('unlocks', $choices['unlocks'], $filters['unlocks'])
            . $this->select('status', $choices['status'], $filters['status'])
            . '<button class="mui-btn mui-btn--sm" type="submit">' . $this->label('apply') . '</button>'
            . '<a class="mui-btn mui-btn--sm mui-btn--ghost" href="?lang=' . rawurlencode($lang) . '">' . $this->label('reset') . '</a>'
            . '</form>'
            . (implode('', $filters) === '' ? '' : '<small>' . $this->label('subset') . '</small>');
    }

    /** @param list<string> $choices */
    private function select(string $name, array $choices, string $selected): string
    {
        if ($selected !== '' && !\in_array($selected, $choices, true)) {
            $choices[] = $selected;
        }

        return '<label>' . $this->label($name) . '<select class="mui-input mui-input--sm" name="' . $name . '">'
            . '<option value="">' . $this->label('any') . '</option>'
            . implode('', array_map(fn (string $value): string => '<option ' . Html::attrs([
                'value' => $value,
                'selected' => $value === $selected,
            ]) . '>' . ($name === 'status' ? $this->label('status.' . $value) : Html::escape($value)) . '</option>', $choices))
            . '</select></label>';
    }

    /**
     * One table, two row groups. Keep the action in a fixed column even when
     * evidence, publisher and release details wrap to multiple lines.
     *
     * @param list<array<string, mixed>> $available
     * @param list<array<string, mixed>> $installed
     */
    private function capabilityTable(array $available, array $installed, bool $installable = true): string
    {
        return PanelHtml::tableWrap($this->catalog->tr('plugins.capabilities')) . '<table class="mui-table admin-capabilities">'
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
        $key = $item[$installed ? 'id' : 'package'] ?? $item['package'] ?? '';
        $unlocks = $item['unlocks'];
        $attributes = Html::attrs([
            'data-capability' => $key,
            'data-kind' => $item['kind'],
            'data-status' => $item['graduation_status'],
            'data-unlocks' => json_encode($unlocks, \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_UNESCAPED_SLASHES),
            'data-search' => $item['search'],
        ]);

        return '<tr ' . $attributes . '>'
            . '<td><code class="admin-capabilities__name">' . Html::escape($key) . '</code>'
            . '<small class="admin-capabilities__kind">' . Html::escape($item['kind']) . '</small></td>'
            . '<td class="admin-capabilities__what">' . Html::escape($item['title'] ?? '')
            . ($unlocks === [] ? '' : '<span class="admin-capabilities__unlocks">' . Html::escape($this->catalog->join($unlocks)) . '</span>')
            . $this->details($item) . '</td>'
            . '<td class="admin-capabilities__act">' . $this->act($key, $item['command'] ?? '', $installed, $installable) . '</td>'
            . '</tr>';
    }

    /**
     * Version labels always describe the published index, including on an installed row.
     * The latest release is covered by the citation only for an exact version match.
     *
     * @param array<string, mixed> $item
     */
    private function details(array $item): string
    {
        $evidence = array_map(self::citation(...), $item['evidence']);
        $state = $item['graduation_status'];
        $tone = match ($state) {
            'current' => ' mui-badge--success',
            'ahead' => ' mui-badge--warning',
            default => '',
        };
        $parts = array_filter([
            $this->publisher($item['provenance']),
            ($item['latest'] ?? '') === '' ? '' : $this->label('latest', $item['latest']),
            $state === 'ungraduated' ? '' : $this->label('graduated', $item['graduated']),
        ]);

        return '<small class="admin-capabilities__details">'
            . ($parts === [] ? '' : '<span>' . implode(' · ', $parts) . '</span>')
            . '<span class="mui-badge' . $tone . '">' . $this->label($state === 'ungraduated' ? 'ungraduated' : 'status.' . $state) . '</span></small>'
            . ($evidence === [] ? '' : '<small class="admin-capabilities__evidence">' . $this->label('evidence') . ' ' . implode(' ', $evidence) . '</small>');
    }

    /** Link only canonical record ids to curated public cards. All other references remain text. */
    private static function citation(string $reference): string
    {
        $code = '<code>' . Html::escape($reference) . '</code>';
        if (preg_match('~\Agreenhouse:(decisions|evidence)/(\d{4})\z~', $reference, $match) !== 1) {
            return $code;
        }

        return '<a href="https://milpahq.com/evidence/' . $match[1] . '/' . $match[2] . '.html"'
            . ' target="_blank" rel="noopener noreferrer">' . $code . '</a>';
    }

    /** @param array<string, string> $provenance */
    private function publisher(array $provenance): string
    {
        if (($provenance['publisher'] ?? '') === '') {
            return '';
        }

        $label = $this->label('publisher', $provenance['publisher']);
        $url = $provenance['repository'] ?? '';
        if (!str_starts_with($url, 'https://') || str_contains($url, '\\') || !filter_var($url, \FILTER_VALIDATE_URL)
            || parse_url($url, \PHP_URL_USER) !== null || parse_url($url, \PHP_URL_PASS) !== null) {
            return $label;
        }

        return '<a href="' . Html::escape($url) . '" rel="noopener noreferrer">' . $label . '</a>';
    }

    /**
     * Only the operation can issue a challenge. Keep its token out of the
     * document and give Escape and the initial focus to cancellation.
     */
    private function confirmation(): string
    {
        $attrs = [
            'aria-label' => $this->catalog->tr('capabilities.review'),
            'data-endpoint' => $this->settings->route . '/capabilities/enable',
        ];
        foreach (['cancelled', 'refused', 'missing', 'expired', 'success', 'failed', 'working'] as $label) {
            $attrs['data-' . $label] = $this->catalog->tr('capabilities.' . $label);
        }

        return '<dialog class="admin-marketplace__dialog" ' . Html::attrs($attrs) . '>'
            . '<form method="dialog"><h4 class="mui-h4">' . $this->label('review') . '</h4>'
            . '<strong><code data-package></code></strong>'
            . '<p>' . $this->label('consequence') . '</p><kbd class="mui-kbd" data-command></kbd>'
            . '<div><button type="submit" value="cancel" class="mui-btn mui-btn--ghost" autofocus>' . $this->label('cancel') . '</button>'
            . '<button type="submit" value="confirm" class="mui-btn mui-btn--primary">' . $this->label('authorize') . '</button></div>'
            . '</form></dialog>';
    }

    private function act(string $key, string $command, bool $installed, bool $installable): string
    {
        return match (true) {
            $key === '' => '',
            $installed => '<span class="admin-capabilities__done">' . Html::escape($this->catalog->tr('capabilities.done')) . '</span>',
            $installable => '<button type="button" class="mui-btn mui-btn--sm admin-enable" data-capability="' . Html::escape($key) . '"'
                . ($command !== '' ? ' data-command="' . Html::escape($command) . '"' : '') . '>'
                . Html::escape($this->catalog->tr('capabilities.install', $key)) . '</button>'
                . '<span class="admin-enable-said" role="status" aria-live="polite" hidden></span>',
            default => '<span class="admin-capabilities__from-terminal">' . Html::escape($this->catalog->tr('capabilities.from_terminal')) . '</span>',
        };
    }
}
