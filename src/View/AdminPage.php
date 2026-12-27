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

namespace Milpa\Admin\View;

use Milpa\Live\Support\DesignTokens;
use Milpa\Admin\AdminSettings;
use Milpa\Admin\I18n\Catalog;
use Milpa\Live\Http\LiveBoot;
use Milpa\Live\Support\ClientRuntime;
use Milpa\Live\ValueObjects\ClientAssets;

/**
 * Wraps the shell into a full HTML document: the design tokens and bundle, the client runtime and Alpine
 * (served by the panel itself, no build step), the declared locale as `lang`.
 *
 * Owns no surface markup — that is the components' — only the document around them: the panel's own
 * stylesheet ({@see PanelAssets::STYLES}: the document painted, a base layer for the raw HTML a section emits, the
 * panel's classes) and the two scripts that keep the viewer's panel preferences: one at the top of `<body>`
 * that applies the stored theme before anything paints, one at the end that stores what the Settings
 * section's `[data-pref]` controls say (`localStorage`, key {@see self::PREFS_KEY}) and applies it — theme
 * on `<html data-theme>`, density on `.mui-shell[data-density]`, the language override by navigating with
 * `?lang=` and keeping it on every in-panel link. Nothing of it is stored on the server; a delegated
 * listener, no per-instance state (greenhouse decisions/0204).
 *
 * **One runtime per page** (greenhouse decisions/0211). The page hand-writes no runtime `<script>` tag any
 * more: given the boot the controller issued and what the compile declared, `LiveBoot::html()` emits — in
 * `<head>`, after the panel's own stylesheets — every declared stylesheet, the boot payload,
 * `milpa-live.js`, `milpa-live-remote.js`, every declared plugin module in declared order, and Alpine
 * LAST, each `defer`, each URL once. The three seed tags (`#milpa-live-signals`, `#milpa-live-persist`,
 * `#milpa-live-computed`) are written here and only here, from the {@see LiveSeeds} the shell merged, so
 * the page never has two places that could disagree about what the store starts with. A document rendered
 * WITHOUT a boot — the 404 of an unknown section, the 500 of a conflict — carries no runtime at all: there
 * is no live component on it to serve.
 */
final class AdminPage
{
    public const PREFS_KEY = 'milpa.admin.prefs';

    public function __construct(
        private readonly AdminSettings $settings,
        private Catalog $catalog,
    ) {
    }

    /** The same document answering in another catalog — a request's `?lang=` — with everything else shared. */
    public function withCatalog(Catalog $catalog): self
    {
        $page = clone $this;
        $page->catalog = $catalog;

        return $page;
    }

    /**
     * The document around a rendered shell.
     *
     * @param LiveBoot|null     $boot   the page's live boot — the endpoint, its session and its CSRF token; null for a
     *                                  document with no live component on it (an error page), which then emits no runtime
     * @param ClientAssets|null $assets what the compile declared — the stylesheets and modules the components need
     * @param LiveSeeds|null    $seeds  the merged signal seeds; the three tags are emitted whenever there is a boot
     */
    public function render(string $shellHtml, string $title = '', ?LiveBoot $boot = null, ?ClientAssets $assets = null, ?LiveSeeds $seeds = null): string
    {
        $documentTitle = $title === '' ? $this->settings->title : $title . ' · ' . $this->settings->title;

        return '<!doctype html>' . "\n"
            . '<html lang="' . self::e($this->catalog->locale()) . '" data-theme="dark">' . "\n"
            . '<head>' . "\n"
            . '<meta charset="utf-8">' . "\n"
            . '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n"
            . '<title>' . self::e($documentTitle) . '</title>' . "\n"
            // 🚨 THE PAGE DECLARES ITS ICON, and until now it declared none — so every load asked for
            // `/favicon.ico` at the ORIGIN ROOT and got a 404, measured on a rendered panel. That root
            // belongs to no plugin, so no plugin could have fixed it with a route: what fixes it is the
            // document saying which icon it has (greenhouse decisions/0286).
            //
            // The tag is `milpa/live-web`'s, like the wordmark: five pages needed one, and five copies
            // of a `<link>` is the duplication that was waiting to happen. The href is OURS — served
            // from this panel's own asset route, with this panel's cache policy.
            . DesignTokens::iconLink($this->settings->assetUrl(DesignTokens::APP_ICON)) . "\n"
            // The panel's stylesheet goes BEFORE the design bundle: its `admin.base` layer is declared first,
            // so it sits under every `milpa.*` layer the bundle declares — the bundle's pieces win over it.
            . $this->stylesheet(PanelAssets::url($this->settings, PanelAssets::STYLES))
            // THE SYSTEM'S TOKENS AND THE SYSTEM'S FACES, not a copy and not a third party. The panel
            // served its own `tokens.css` — the system's file minus `--space-32` — and took its type
            // from `fonts.googleapis.com` through the vendored bundle's first line. Both are the same
            // mistake in two shapes: a surface that supplies the design system instead of asking for
            // it (greenhouse decisions/0309).
            . $this->stylesheet($this->settings->assetUrl(DesignTokens::TOKENS))
            . $this->stylesheet($this->settings->assetUrl(DesignTokens::FONTS))
            . $this->stylesheet($this->settings->assetUrl(PanelAssets::BUNDLE))
            // Only the versions of `milpa/live-web` that ship it: the older ones print those rules inline.
            . (PanelAssets::path(PanelAssets::LAYOUT) === null ? '' : $this->stylesheet(PanelAssets::url($this->settings, PanelAssets::LAYOUT)))
            // A guest's stylesheets come after the panel's, unlayered, so a component keeps the look it declared;
            // its modules are deferred, so their position in the head costs nothing (decisions/0211).
            . $this->runtime($boot, $assets, $seeds)
            . '</head>' . "\n"
            . '<body class="mui-body milpa-admin">' . "\n"
            . $this->script(PanelAssets::EARLY, ' data-admin-prefs="early" data-key="' . self::PREFS_KEY . '"')
            . $shellHtml . "\n"
            . $this->script(PanelAssets::PREFS, ' data-admin-prefs="delegated" data-key="' . self::PREFS_KEY . '" data-root="' . self::e($this->settings->route) . '"')
            . $this->script(PanelAssets::PANEL)
            . '</body>' . "\n"
            . '</html>' . "\n";
    }

    /** A plain error document in the same skin — the 404 of an unknown section, the 500 of a conflict. */
    public function error(int $status, string $message): string
    {
        $shell = '<main class="mui-shell__main milpa-admin-error"><h1 class="mui-h1">' . $status . '</h1><p class="mui-alert mui-alert--warning">' . self::e($message) . '</p>'
            . '<p><a class="mui-btn mui-btn--ghost" href="' . self::e($this->settings->route) . '">' . self::e($this->settings->title) . '</a></p></main>';

        return $this->render($shell, (string) $status);
    }

    /**
     * Where the panel serves each runtime file — its own asset route, so no build step and no CDN
     * ({@see \Milpa\Admin\Controllers\AssetsController} reads them out of `milpa/live-web`).
     *
     * @return array<string, string>
     */
    public function runtimeUrls(): array
    {
        return [
            ClientRuntime::LOCAL => PanelAssets::url($this->settings, ClientRuntime::LOCAL),
            ClientRuntime::REMOTE => PanelAssets::url($this->settings, ClientRuntime::REMOTE),
            ClientRuntime::ALPINE => PanelAssets::url($this->settings, ClientRuntime::ALPINE),
        ];
    }

    /**
     * The three seed tags and everything {@see LiveBoot::html()} emits — nothing at all without a boot.
     * The seeds are DATA (`type="application/json"`): `</` is escaped so a value can never close the tag.
     */
    private function runtime(?LiveBoot $boot, ?ClientAssets $assets, ?LiveSeeds $seeds): string
    {
        if ($boot === null) {
            return '';
        }
        $seeds ??= LiveSeeds::empty();
        $assets ??= ClientAssets::empty();
        // A guest that declares the runtime knows its plain address, which is the same file.
        $plain = array_map($this->settings->assetUrl(...), [ClientRuntime::LOCAL, ClientRuntime::REMOTE, ClientRuntime::ALPINE]);
        $assets = new ClientAssets(scripts: array_values(array_diff($assets->scripts, $plain)), styles: $assets->styles);

        return self::seedTag('milpa-live-signals', $seeds->signals === [] ? new \stdClass() : $seeds->signals)
            . self::seedTag('milpa-live-persist', $seeds->persist)
            . self::seedTag('milpa-live-computed', $seeds->computed === [] ? new \stdClass() : $seeds->computed)
            . $boot->html($this->runtimeUrls(), $assets) . "\n";
    }

    /** One seed tag, JSON-encoded and safe inside a `<script>` element. */
    private static function seedTag(string $id, mixed $value): string
    {
        $json = json_encode($value, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);

        return '<script id="' . $id . '" type="application/json">' . str_replace('</', '<\/', $json) . '</script>' . "\n";
    }

    /** One of the panel's own scripts. What it needs to know about this page travels in `data-*`, which is not code. */
    private function script(string $name, string $data = ''): string
    {
        return '<script src="' . self::e(PanelAssets::url($this->settings, $name)) . '"' . $data . '></script>' . "\n";
    }

    private function stylesheet(string $url): string
    {
        return '<link rel="stylesheet" href="' . self::e($url) . '">' . "\n";
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
