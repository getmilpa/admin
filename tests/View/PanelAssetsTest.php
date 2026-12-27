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

namespace Milpa\Admin\Tests\View;

use Milpa\Admin\AdminSettings;
use Milpa\Admin\Controllers\AssetsController;
use Milpa\Admin\I18n\Catalog;
use Milpa\Admin\View\AdminPage;
use Milpa\Admin\View\PanelAssets;
use Milpa\Live\ValueObjects\ClientAssets;
use Milpa\Live\Http\LiveBoot;
use Milpa\Live\Support\ClientRuntime;
use Milpa\Live\Support\ComponentStyles;
use PHPUnit\Framework\TestCase;

/** The files the panel's document names: every one is served, and a changed one is a new address. */
final class PanelAssetsTest extends TestCase
{
    /**
     * The responses are `immutable` for a year, so a browser that visited yesterday never asks again for the
     * same address. Rules and code that used to travel inside each page were always today's; now the address
     * has to say which ones they are. The runtime too: its renderers and its scripts change together.
     */
    public function testTheAddressChangesWithTheContent(): void
    {
        $settings = new AdminSettings(route: '/panel');
        foreach ([PanelAssets::STYLES, PanelAssets::EARLY, PanelAssets::PREFS, PanelAssets::PANEL, ClientRuntime::LOCAL, ClientRuntime::REMOTE, ClientRuntime::ALPINE] as $name) {
            $served = (string) (new AssetsController())->file($name)->getBody();
            self::assertNotSame('', $served, $name);
            self::assertSame('/panel/assets/' . $name . '?v=' . substr(hash('sha256', $served), 0, 12), PanelAssets::url($settings, $name));
        }
        self::assertSame('/panel/assets/not-shipped.js', PanelAssets::url($settings, 'not-shipped.js'), 'no content, no version');
    }

    public function testEveryFileTheDocumentNamesIsServedWithItsType(): void
    {
        $html = (new AdminPage(new AdminSettings(route: '/panel'), new Catalog()))->render('', '', new LiveBoot('/panel/live', 's', 't'));
        preg_match_all('~<(link|script)\b[^>]*? (?:href|src)="/panel/assets/([^"?]+)(\?v=[0-9a-f]{12})?"~', $html, $found, PREG_SET_ORDER);

        $names = array_column($found, 2);
        foreach (['admin.css', 'bundle.css', 'admin-early.js', 'admin-prefs.js', 'admin-panel.js', 'milpa-live.js', 'alpine.min.js'] as $expected) {
            self::assertContains($expected, $names);
        }
        self::assertSame($names, array_values(array_unique($names)), 'each one once');
        foreach ($found as [, $tag, $name]) {
            $response = (new AssetsController())->file($name);
            self::assertSame(200, $response->getStatusCode(), $name);
            $type = match (true) {
                $tag === 'script' => '~^(?:text|application)/javascript\b~',
                str_ends_with($name, '.svg') => '~^image/svg\+xml$~',
                default => '~^text/css\b~',
            };
            self::assertMatchesRegularExpression($type, $response->getHeaderLine('Content-Type'), $name);
        }
    }

    /**
     * A guest composes with the panel's `dashboard-grid` and `dashboard-panel`. From the version of
     * `milpa/live-web` that ships their rules as a file, no attribute says how wide they are: without the link
     * they collapse. An older one has no such file, and a link to it would be a 404 on every page.
     */
    public function testTheLayoutRulesAreLinkedExactlyWhenLiveWebShipsThem(): void
    {
        $settings = new AdminSettings(route: '/panel');
        $html = (new AdminPage($settings, new Catalog()))->render('');
        $shipped = class_exists(ComponentStyles::class) ? ComponentStyles::path('milpa-live-web.css') : null;

        self::assertSame($shipped === null ? 0 : 1, substr_count($html, 'milpa-live-web.css'));
        $response = (new AssetsController())->file('milpa-live-web.css');
        self::assertSame($shipped === null ? 404 : 200, $response->getStatusCode());
        if ($shipped !== null) {
            self::assertSame((string) file_get_contents($shipped), (string) $response->getBody());
            self::assertGreaterThan(strpos($html, 'bundle.css'), strpos($html, PanelAssets::url($settings, 'milpa-live-web.css')));
        }
    }

    /** A page names a dozen files: reading them all again for each request is work whose answer does not change. */
    public function testAFileIsHashedOnceForEveryPageOfTheProcess(): void
    {
        $settings = new AdminSettings(route: '/panel');
        PanelAssets::url($settings, PanelAssets::STYLES);
        $read = self::bytesRead();
        for ($page = 0; $page < 50; $page++) {
            PanelAssets::url($settings, PanelAssets::STYLES);
        }

        self::assertLessThan(filesize((string) PanelAssets::path(PanelAssets::STYLES)), self::bytesRead() - $read);
        self::assertStringStartsWith('/other/assets/admin.css?v=', PanelAssets::url(new AdminSettings(route: '/other'), PanelAssets::STYLES), 'the route is not part of what is remembered');
    }

    /** What this process has read from files so far, as the kernel counts it. */
    private static function bytesRead(): int
    {
        $io = is_readable('/proc/self/io') ? (string) file_get_contents('/proc/self/io') : '';
        if (preg_match('/^rchar: (\d+)/m', $io, $found) !== 1) {
            self::markTestSkipped('this system does not count what a process reads');
        }

        return (int) $found[1];
    }

    public function testOnlyWhatThePanelShipsHasAPath(): void
    {
        foreach (['', '.', '../composer.json', 'milpa/bundle.css', 'admin.css/', 'admin.php', 'ADMIN.CSS'] as $name) {
            self::assertNull(PanelAssets::path($name), $name);
        }
    }

    /**
     * A guest may declare the runtime by the panel's own address (greenhouse decisions/0211), and it knows the
     * plain one. A second Alpine on a page cannot be guarded against, so that declaration names the same file.
     */
    public function testAGuestThatDeclaresTheRuntimeByItsPlainAddressDoesNotLoadItTwice(): void
    {
        $guest = new ClientAssets(scripts: ['/panel/assets/alpine.min.js', '/guest/view.js', '/panel/assets/milpa-live.js'], styles: ['/guest/view.css']);
        $html = (new AdminPage(new AdminSettings(route: '/panel'), new Catalog()))->render('', '', new LiveBoot('/panel/live', 's', 't'), $guest);

        self::assertSame(1, substr_count($html, 'alpine.min.js'));
        self::assertSame(1, substr_count($html, 'milpa-live.js'));
        self::assertSame(1, substr_count($html, '/guest/view.js'));
        self::assertSame(1, substr_count($html, '/guest/view.css'));
    }
}
