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
 * Read-only catalogue of the operations a booted CommandProvider declared.
 *
 * The panel lists what a plugin said it can do. It never offers a form, a button
 * or a script that would run one of those operations: invoking them stays on the
 * operation's own governed surface.
 *
 * @internal
 */
final readonly class PluginOperationsRenderer
{
    /** The same locale as the enclosing plugins section. */
    public function __construct(private Catalog $catalog)
    {
    }

    /**
     * The catalogue, or an empty string when no plugin row carries operations.
     *
     * @param list<array<string, mixed>> $plugins
     */
    public function render(array $plugins): string
    {
        $blocks = [];
        foreach ($plugins as $row) {
            if (!\array_key_exists('operations', $row) && !\array_key_exists('operations_error', $row)) {
                continue;
            }
            $blocks[] = $this->plugin($row);
        }
        if ($blocks === []) {
            return '';
        }

        return '<section class="admin-operations">'
            . '<h3 class="mui-h3">' . Html::escape($this->catalog->tr('plugins.operations.heading')) . '</h3>'
            . '<p class="admin-operations__hint">' . Html::escape($this->catalog->tr('plugins.operations.readonly')) . '</p>'
            . implode("\n", $blocks)
            . '</section>';
    }

    /** @param array<string, mixed> $row */
    private function plugin(array $row): string
    {
        $operations = PanelHtml::rows($row['operations'] ?? null);
        $error = \is_string($row['operations_error'] ?? null) ? $row['operations_error'] : '';
        $body = $error === '' ? '' : PanelHtml::notice($this->catalog->tr('plugins.operations.error', $error), 'warning');
        if ($operations !== []) {
            $body .= $this->table($operations);
        } elseif ($error === '') {
            $body .= PanelHtml::notice($this->catalog->tr('plugins.operations.empty'));
        }

        return '<details class="mui-disclosure admin-operations__plugin">'
            . '<summary>'
            . '<span class="admin-operations__name">' . Html::escape((string) ($row['name'] ?? '')) . '</span>'
            . '<span class="mui-badge">' . Html::escape((string) \count($operations)) . '</span>'
            . '<span class="admin-operations__count">' . Html::escape($this->catalog->tr('plugins.operations.count_label')) . '</span>'
            . '</summary>'
            . $body
            . '</details>';
    }

    /** @param list<array<string, mixed>> $operations */
    private function table(array $operations): string
    {
        return PanelHtml::table(
            $this->catalog,
            [
                'plugins.operations.col.name',
                'plugins.operations.col.description',
                'plugins.operations.col.kind',
                'plugins.operations.col.surfaces',
                'plugins.operations.col.scopes',
                'plugins.operations.col.effects',
                'plugins.operations.col.inputs',
            ],
            array_map($this->operation(...), $operations),
            $this->catalog->tr('plugins.operations.heading'),
        );
    }

    /** @param array<string, mixed> $operation */
    private function operation(array $operation): string
    {
        $mutating = ($operation['mutating'] ?? false) === true;
        $description = \is_string($operation['description'] ?? null) ? $operation['description'] : '';

        return '<tr>'
            . '<td><code>' . Html::escape((string) ($operation['name'] ?? '')) . '</code></td>'
            . '<td>' . Html::escape($description === '' ? $this->catalog->tr('none') : $description) . '</td>'
            . '<td><span class="mui-badge ' . ($mutating ? 'mui-badge--warning' : 'mui-badge--success') . '">'
            . Html::escape($this->catalog->tr($mutating ? 'plugins.operations.mutating' : 'plugins.operations.read'))
            . '</span></td>'
            . '<td>' . $this->surfaces($operation['surfaces'] ?? null) . '</td>'
            . '<td>' . $this->joined($operation['scopes'] ?? null) . '</td>'
            . '<td>' . $this->effects($operation['effects'] ?? null) . '</td>'
            . '<td>' . $this->inputs($operation['inputs'] ?? null) . '</td>'
            . '</tr>';
    }

    /** An empty list is the Operation default: every surface, not a named subset. */
    private function surfaces(mixed $surfaces): string
    {
        $names = PanelHtml::strings($surfaces);
        if ($names === []) {
            return Html::escape($this->catalog->tr('plugins.operations.surfaces_all'));
        }

        return Html::escape($this->catalog->join($names));
    }

    private function joined(mixed $items): string
    {
        $names = PanelHtml::strings($items);

        return Html::escape($names === [] ? $this->catalog->tr('none') : $this->catalog->join($names));
    }

    private function effects(mixed $effects): string
    {
        if (!\is_array($effects)) {
            return Html::escape($this->catalog->tr('none'));
        }
        $parts = [];
        foreach (['mutation', 'externality', 'reversibility', 'authority', 'subject'] as $axis) {
            $value = $effects[$axis] ?? null;
            if (!\is_string($value) || $value === '') {
                continue;
            }
            $parts[] = $this->catalog->tr('plugins.operations.effect.' . $axis) . ' ' . $value;
        }

        return Html::escape($parts === [] ? $this->catalog->tr('none') : implode(' · ', $parts));
    }

    private function inputs(mixed $inputs): string
    {
        $rows = PanelHtml::rows($inputs);
        if ($rows === []) {
            return Html::escape($this->catalog->tr('none'));
        }
        $items = [];
        foreach ($rows as $input) {
            $name = \is_string($input['name'] ?? null) ? $input['name'] : '';
            $type = \is_string($input['type'] ?? null) ? $input['type'] : '';
            $description = \is_string($input['description'] ?? null) ? $input['description'] : '';
            $required = ($input['required'] ?? false) === true;
            $meta = array_filter([
                $type,
                $this->catalog->tr($required ? 'plugins.operations.required' : 'plugins.operations.optional'),
            ], static fn (string $part): bool => $part !== '');
            $text = $name . ' (' . implode(', ', $meta) . ')';
            if ($description !== '') {
                $text .= ' — ' . $description;
            }
            $items[] = '<li>' . Html::escape($text) . '</li>';
        }

        return '<ul class="admin-operations__inputs">' . implode('', $items) . '</ul>';
    }
}
