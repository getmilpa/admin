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

use Milpa\Admin\AdminSettings;
use Milpa\Live\Support\ClientRuntime;
use Milpa\Live\Support\ComponentStyles;
use Milpa\Live\Support\DesignTokens;

/**
 * Every static file the panel serves: where it lives, what it is, and the address a page gives it.
 *
 * Nothing here is inside a page (greenhouse decisions/0675): a policy of `script-src 'self'; style-src 'self'`
 * refuses inline code, so the panel's rules and its scripts are files like the rest.
 *
 * The panel's own live in `resources/`, its vendored component bundle in `assets/milpa/`, and the design system
 * and the client runtime in `milpa/live-web`.
 */
final class PanelAssets
{
    /** The panel's stylesheet, linked before the design bundle: its base layer has to be declared first. */
    public const STYLES = 'admin.css';

    /** The stored theme, applied before the first paint. */
    public const EARLY = 'admin-early.js';

    /** The preference controls. */
    public const PREFS = 'admin-prefs.js';

    /** The buttons and filters of the panel's sections. */
    public const PANEL = 'admin-panel.js';

    /** The component layers, vendored from `@milpa/design`. */
    public const BUNDLE = 'bundle.css';

    /** The rules `milpa/live-web` renderers need, in the versions that no longer print them as attributes. */
    public const LAYOUT = 'milpa-live-web.css';

    /**
     * The file behind a name, or null for anything the panel does not serve.
     *
     * 🚨 `DesignTokens::path()` IS A WHITELIST and answers null for anything that family does not own, so asking
     * it is both the resolution and the guard: a second list here could only disagree with it, and the name that
     * fell out of the second list would 404 while the file sat right there (greenhouse decisions/0309).
     */
    public static function path(string $name): ?string
    {
        $package = \dirname(__DIR__, 2);
        return match ($name) {
            self::STYLES, self::EARLY, self::PREFS, self::PANEL => $package . '/resources/' . $name,
            self::BUNDLE => $package . '/assets/milpa/' . $name,
            // The class is newer than the oldest `milpa/live-web` this panel accepts.
            self::LAYOUT => class_exists(ComponentStyles::class) ? ComponentStyles::path($name) : null,
            ClientRuntime::LOCAL, ClientRuntime::REMOTE, ClientRuntime::ALPINE => ClientRuntime::path($name),
            default => DesignTokens::path($name),
        };
    }

    /** The media type of a name {@see self::path()} answers. */
    public static function contentType(string $name): string
    {
        return str_ends_with($name, '.js') ? ClientRuntime::contentType() : DesignTokens::contentType($name);
    }

    /**
     * The address of a file, which names its content.
     *
     * {@see \Milpa\Admin\Controllers\AssetsController} tells browsers to keep a response for a year without
     * asking again. A page and its code change together, so an updated panel needs addresses nobody has kept.
     * Each file is read once per process, which also serves the code of the version it started with.
     */
    public static function url(AdminSettings $settings, string $name): string
    {
        /** @var array<string, string> $marks */
        static $marks = [];
        $path = self::path($name);
        $marks[$name] ??= $path !== null && is_file($path) ? '?v=' . substr((string) hash_file('sha256', $path), 0, 12) : '';

        return $settings->assetUrl($name) . $marks[$name];
    }
}
