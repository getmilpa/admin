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
use Milpa\Admin\I18n\Catalog;
use Milpa\Live\Support\Html;
use Milpa\Live\ValueObjects\StateSnapshot;

/**
 * Render local preferences and the effective panel configuration with masked secrets.
 *
 * @internal
 */
final readonly class SettingsPanelRenderer
{
    public function __construct(private Catalog $catalog)
    {
    }

    /**
     * The Settings section: the viewer's panel preferences (browser-local, `[data-pref]` controls the page's
     * delegated script stores and applies), then the read-only configuration table — key, value, source —
     * with the empty state's snippet when the app declared nothing (worded «entirely on defaults» only when
     * every source IS a default; under the default line, the instruction and the same key whole with the
     * passkey gate as the alternative), the
     * notice that names the passkey gate when that is the gate in effect, and the danger notice when the
     * declared gate cannot be carried: one that names each defective entry, or one that names what was
     * received when it was not a list at all.
     */
    public function render(StateSnapshot $state): string
    {
        $data = $state->data;
        $gate = (string) ($data['gate'] ?? '');
        $unresolved = PanelHtml::strings($data['unresolved'] ?? null);
        $rows = PanelHtml::rows($data['rows'] ?? null);

        return implode("\n", array_filter([
            '<h2 class="mui-h2">' . Html::escape($this->catalog->tr('settings.heading')) . '</h2>',
            $this->preferences((string) ($data['locale'] ?? AdminSettings::DEFAULT_LOCALE)),
            '<h3 class="mui-h3">' . Html::escape($this->catalog->tr('settings.config')) . '</h3>',
            '<p class="admin-settings__hint">' . Html::escape($this->catalog->tr('settings.config.hint')) . '</p>',
            ($data['declared'] ?? false) === true ? '' : PanelHtml::notice($this->catalog->tr(self::allDefault($rows) ? 'settings.empty' : 'settings.empty.partial'))
                . "\n" . '<pre class="admin-snippet"><code>' . Html::escape((string) ($data['snippet'] ?? '')) . $this->passkeySnippet($data) . '</code></pre>',
            $gate === AdminSettings::GATE_PASSKEY ? PanelHtml::notice($this->catalog->tr('gate.passkey')) : '',
            $unresolved === [] ? '' : PanelHtml::notice(
                ($data['malformed'] ?? false) === true
                    ? $this->catalog->tr('settings.malformed', $this->catalog->join($unresolved))
                    : $this->catalog->tr('settings.unresolved', $this->catalog->join(array_map(static fn (string $name): string => '«' . $name . '»', $unresolved))),
                'danger',
            ),
            PanelHtml::table($this->catalog, ['col.key', 'col.value', 'col.source'], array_map(
                fn (array $row): string => $this->settingRow($row, $unresolved, $gate),
                $rows,
            )),
        ]));
    }

    /**
     * The snippet's alternative — the instruction, a comment in the catalog's language («replace the
     * middleware entry with»), then the code the source gives on its own line: the whole `admin` key with
     * the passkey gate, pasteable as-is, never a fragment inside a comment — or nothing when the state
     * carries no such line.
     *
     * @param array<string, mixed> $data
     */
    private function passkeySnippet(array $data): string
    {
        $line = $data['passkeySnippet'] ?? null;

        return \is_string($line) && $line !== ''
            ? "\n// " . Html::escape($this->catalog->tr('settings.snippet.passkey')) . "\n" . Html::escape($line)
            : '';
    }

    /**
     * True when every row's source is `default` — the wording «entirely on defaults» is earned, not assumed.
     *
     * @param list<array<mixed>> $rows
     */
    private static function allDefault(array $rows): bool
    {
        return array_filter($rows, static fn (array $row): bool => ($row['source'] ?? AdminSettings::SOURCE_DEFAULT) !== AdminSettings::SOURCE_DEFAULT) === [];
    }

    /**
     * One configuration row. The secret's value is only where it came from, behind the mask glyph. A
     * declared middleware list with a defective entry wears the danger badge on the value; the one that
     * is app-runtime's passkey gate wears the `passkey` badge — the panel names it, that is all; a key the
     * panel rejected shows the EFFECTIVE value, what the app declared next to it, and the danger badge
     * on the source — never `default` for something the app did write.
     *
     * @param array<mixed> $row
     * @param list<string> $unresolved
     * @param string       $gate       the gate as the panel names it — `passkey` badges the middleware row
     */
    private function settingRow(array $row, array $unresolved, string $gate): string
    {
        $key = (string) ($row['key'] ?? '');
        $value = (string) ($row['value'] ?? '');
        $source = match ($row['source'] ?? '') {
            AdminSettings::SOURCE_CONFIG => AdminSettings::SOURCE_CONFIG,
            AdminSettings::SOURCE_REJECTED => AdminSettings::SOURCE_REJECTED,
            default => AdminSettings::SOURCE_DEFAULT,
        };
        $rejected = $source === AdminSettings::SOURCE_REJECTED;
        $declaredAs = \is_string($row['declared'] ?? null) ? $row['declared'] : null;
        $broken = $key === 'middleware' && $unresolved !== [] && !$rejected;
        $passkey = $key === 'middleware' && $gate === AdminSettings::GATE_PASSKEY && !$broken && !$rejected;

        $valueHtml = match ($key) {
            'secret' => '<span class="admin-settings__secret" aria-hidden="true">' . Html::escape($this->catalog->tr('settings.secret.mask')) . '</span>'
                . Html::escape($this->catalog->tr(self::secretKey($value))),
            default => '<code>' . Html::escape($value) . '</code>'
                . ($broken ? ' <span class="mui-badge mui-badge--danger">' . Html::escape($this->catalog->tr('settings.unresolved.badge')) . '</span>' : '')
                . ($passkey ? ' <span class="mui-badge mui-badge--success">' . Html::escape($this->catalog->tr('gate.kind.passkey')) . '</span>' : '')
                . ($rejected && $declaredAs !== null ? ' <span class="admin-settings__declared">' . Html::escape($this->catalog->tr('settings.declared_as', $declaredAs)) . '</span>' : ''),
        };
        $badge = match ($source) {
            AdminSettings::SOURCE_CONFIG => ' mui-badge--accent',
            AdminSettings::SOURCE_REJECTED => ' mui-badge--danger',
            default => '',
        };
        $rowClass = match (true) {
            $broken => ' class="admin-settings__row--unresolved"',
            $rejected => ' class="admin-settings__row--rejected"',
            default => '',
        };

        return '<tr' . $rowClass . '>'
            . '<td><code>' . Html::escape($key) . '</code></td>'
            . '<td>' . $valueHtml . '</td>'
            . '<td><span class="mui-badge' . $badge . '">' . Html::escape($this->catalog->tr('settings.source.' . $source)) . '</span></td></tr>';
    }

    /** The catalog key for a secret's provenance token — never the secret, which never reaches this renderer. */
    private static function secretKey(string $source): string
    {
        return match ($source) {
            AdminSettings::SECRET_ADMIN => 'settings.secret.admin',
            AdminSettings::SECRET_LIVE => 'settings.secret.live',
            AdminSettings::SECRET_STORAGE => 'settings.secret.storage',
            AdminSettings::SECRET_PROCESS => 'settings.secret.process',
            default => 'settings.secret.derived',
        };
    }

    /**
     * The «Panel preferences» panel (a `mui-card` with its header and body, {@see PanelHtml::header()}):
     * theme and density (this browser only, applied in place) and the language override (sent as `?lang=`
     * with each request, stored only in this browser) — plain controls tagged `data-pref`, no state of
     * their own; the page's delegated script owns them.
     */
    private function preferences(string $serverLocale): string
    {
        $languages = ['server' => $this->catalog->tr('settings.lang.server', $serverLocale)]
            + array_combine(Catalog::locales(), Catalog::locales());

        return '<article class="mui-card admin-panel admin-settings__prefs">'
            . PanelHtml::header(Html::escape($this->catalog->tr('settings.prefs')))
            . '<div class="mui-card__body admin-panel__body">'
            . '<p class="admin-settings__hint">' . Html::escape($this->catalog->tr('settings.prefs.hint')) . '</p>'
            . '<form class="admin-prefs" data-prefs="">'
            . $this->select('theme', 'settings.pref.theme', [
                'dark' => $this->catalog->tr('settings.theme.dark'),
                'light' => $this->catalog->tr('settings.theme.light'),
                'system' => $this->catalog->tr('settings.theme.system'),
            ])
            . $this->select('density', 'settings.pref.density', [
                'comfortable' => $this->catalog->tr('settings.density.comfortable'),
                'compact' => $this->catalog->tr('settings.density.compact'),
            ])
            . $this->select('lang', 'settings.pref.lang', $languages, $this->catalog->tr('settings.pref.lang.hint'))
            . '</form>'
            . '</div>'
            . '</article>';
    }

    /**
     * One preference: a `mui-field` — label, the select, the hint when there is one.
     *
     * @param array<string, string> $options value → label
     */
    private function select(string $pref, string $labelKey, array $options, string $hint = ''): string
    {
        return '<label class="mui-field admin-prefs__field" for="admin-pref-' . $pref . '"><span class="mui-field__label">' . Html::escape($this->catalog->tr($labelKey)) . '</span>'
            . '<select class="mui-input mui-input--sm" data-pref="' . $pref . '" id="admin-pref-' . $pref . '">'
            . implode('', array_map(
                static fn (string $value, string $label): string => '<option value="' . Html::escape($value) . '">' . Html::escape($label) . '</option>',
                array_keys($options),
                $options,
            )) . '</select>'
            . ($hint === '' ? '' : '<small class="mui-field__hint">' . Html::escape($hint) . '</small>')
            . '</label>';
    }
}
