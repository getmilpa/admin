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

use Milpa\Admin\AdminPlugin;
use Milpa\Admin\AdminSettings;
use Milpa\Admin\Components\HouseComponent;
use Milpa\Admin\Controllers\AdminController;
use Milpa\Admin\I18n\Catalog;
use Milpa\Admin\Rendering\AdminHtmlRenderer;
use Milpa\Admin\Rendering\PluginsPanelRenderer;
use Milpa\Admin\Tests\Support\InlineCode;
use Milpa\Admin\View\AdminPage;
use Milpa\Container\DIContainer;
use Milpa\Http\Routing\HandlerReference;
use Milpa\Http\Routing\Route;
use Milpa\Http\Routing\RouteResult;
use Milpa\Live\Security\HmacStateSigner;
use Milpa\Live\Security\SignedXhtmlStateTransferCodec;
use Milpa\Live\ValueObjects\StateSnapshot;
use Milpa\Live\Transport\XhtmlStateTransferCodec;
use Milpa\Runtime\Kernel;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * greenhouse decisions/0675: nothing the panel writes needs `unsafe-inline`. Its code and its rules are
 * files it serves; what changes from page to page is an attribute or a JSON block, which are data.
 */
final class ThePanelRunsUnderAStrictPolicyTest extends TestCase
{
    /** Every native section, through the real controller, plus the index and the page of an unknown section. */
    public function testNoPageOfThePanelCarriesInlineCode(): void
    {
        $container = new DIContainer();
        $kernel = Kernel::boot(['root' => sys_get_temp_dir(), 'plugins' => [AdminPlugin::class], 'config' => [], 'container' => $container]);
        $container->registerService(Kernel::class, $kernel);
        $controller = $container->get(AdminController::class);
        \assert($controller instanceof AdminController);
        $admin = array_values(array_filter($kernel->plugins(), static fn (object $plugin): bool => $plugin instanceof AdminPlugin))[0];

        $pages = ['index' => (string) $controller->index(new ServerRequest('GET', '/milpa/admin'))->getBody()];
        foreach (['unknown', ...array_map(static fn ($section): string => $section->id, $admin->adminSections())] as $id) {
            $route = new Route(path: '/milpa/admin/s/{id}', handler: HandlerReference::method(AdminController::class, 'section'));
            $request = (new ServerRequest('GET', '/milpa/admin/s/' . $id))->withAttribute(RouteResult::ATTRIBUTE, RouteResult::matched($route, ['id' => $id]));
            $pages[$id] = (string) $controller->section($request)->getBody();
        }

        self::assertGreaterThan(6, \count($pages));
        self::assertStringContainsString('404', $pages['unknown']);
        foreach ($pages as $id => $page) {
            self::assertStringContainsString('milpa-admin', $page, $id);
            self::assertSame([], InlineCode::in($page), $id);
        }
    }

    /** The two states a fresh house does not reach: an update to take, and a capability to install. */
    public function testTheButtonsThatActCarryTheirWordsAndEndpointsAsData(): void
    {
        $settings = new AdminSettings(route: '/custom/admin');
        $codec = new SignedXhtmlStateTransferCodec(new XhtmlStateTransferCodec(), new HmacStateSigner('test-secret-0123456789'), null);
        $house = (string) (new \ReflectionMethod(AdminHtmlRenderer::class, 'house'))->invoke(
            new AdminHtmlRenderer($codec, new Catalog('es'), $settings),
            new StateSnapshot('h', HouseComponent::NAME, '1', [
                'divergence' => ['born' => 'v1', 'customized' => 0, 'deleted' => 0, 'untouched' => 1],
                'reconciliation' => ['latest' => 'v2', 'summary' => ['actionable' => 1], 'rows' => [['path' => 'new.php', 'status' => 'added']]],
            ], ['principal' => '']),
        );
        $plugins = (new PluginsPanelRenderer(new Catalog(), $settings))->render(new StateSnapshot('p', 'admin-plugins', '1', [
            'installable' => true,
            'capabilities' => ['available' => [['package' => 'milpa/queue']]],
        ]));

        self::assertSame([], InlineCode::in($house));
        self::assertSame([], InlineCode::in($plugins));
        self::assertStringNotContainsString('<script', $house . $plugins, 'a section draws; the page loads the code once');

        $es = new Catalog('es');
        $check = self::button($house, 'admin-fwcheck');
        self::assertSame('/custom/admin/framework/check', $check['data-endpoint'] ?? null);
        $apply = self::button($house, 'admin-fwapply');
        self::assertSame('/custom/admin/framework/apply', $apply['data-endpoint'] ?? null);
        foreach (['working' => 'working', 'failed' => 'failed', 'unreachable' => 'unreachable'] as $name => $key) {
            self::assertSame($es->tr('house.update.' . $key), $check['data-' . $name] ?? null);
        }
        foreach (['working' => 'applying', 'refused' => 'refused', 'done' => 'applied'] as $name => $key) {
            self::assertSame($es->tr('house.update.' . $key), $apply['data-' . $name] ?? null);
        }
    }

    /** The control: the judge above sees each thing the policy blocks, and lets data through. */
    #[DataProvider('markup')]
    public function testTheJudgeSeesInlineCode(string $html, int $expected): void
    {
        self::assertCount($expected, InlineCode::in($html));
    }

    /** @return iterable<string, array{string, int}> */
    public static function markup(): iterable
    {
        yield 'a script' => ['<p>a</p><script>a()</script>', 1];
        yield 'a script with an attribute' => ['<script data-admin-prefs="early">a()</script>', 1];
        yield 'a module' => ['<script type="module">a()</script>', 1];
        yield 'a style' => ["<style>\na{}</style>", 1];
        yield 'a style attribute' => ['<i style="width:1%">', 1];
        yield 'an event attribute' => ["<i ONCLICK='a()'>", 1];
        yield 'a file' => ['<script src="/a.js" defer></script><link rel="stylesheet" href="/a.css">', 0];
        yield 'data' => ['<script type="application/json">{"a":"<i style=1>"}</script><script type="application/milpa+xhtml"><a/></script>', 0];
        yield 'text that mentions it' => ['<p title="style=1">style="x" &lt;script&gt;</p><!-- <script>a()</script> -->', 0];
    }

    /** A page with no live component on it still loads the panel's own code, and only from the panel. */
    public function testAnErrorPageIsStrictToo(): void
    {
        $html = (new AdminPage(new AdminSettings(route: '/custom/admin'), new Catalog()))->error(500, 'no <b>');

        self::assertSame([], InlineCode::in($html));
        self::assertStringContainsString('href="/custom/admin/assets/admin.css?v=', $html);
    }

    /** @return array<string, string> the attributes of the one button with this class, as a browser reads them */
    private static function button(string $html, string $class): array
    {
        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR);
        $found = (new \DOMXPath($document))->query('//button[contains(@class, "' . $class . '")]');
        self::assertNotFalse($found);
        self::assertCount(1, $found);
        $button = $found->item(0);
        \assert($button instanceof \DOMElement);
        $attributes = [];
        foreach ($button->attributes as $attribute) {
            $attributes[$attribute->nodeName] = (string) $attribute->nodeValue;
        }

        return $attributes;
    }
}
