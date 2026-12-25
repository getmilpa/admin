<?php

/**
 * This file is part of milpa/admin.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/admin
 */

declare(strict_types=1);

namespace Milpa\Admin\Tests\Rendering;

use Milpa\Admin\AdminSettings;
use Milpa\Admin\Components\DevToolsComponent;
use Milpa\Admin\Components\IdentityComponent;
use Milpa\Admin\Components\RoutesComponent;
use Milpa\Admin\Components\SettingsComponent;
use Milpa\Admin\Components\StackComponent;
use Milpa\Admin\I18n\Catalog;
use Milpa\Admin\Rendering\DevToolsPanelRenderer;
use Milpa\Admin\Rendering\IdentityPanelRenderer;
use Milpa\Admin\Rendering\PanelHtml;
use Milpa\Admin\Rendering\RoutesPanelRenderer;
use Milpa\Admin\Rendering\SettingsPanelRenderer;
use Milpa\Admin\Rendering\StackPanelRenderer;
use Milpa\Live\ValueObjects\StateSnapshot;
use Milpa\Runtime\Stack\ResolvedEnv;
use PHPUnit\Framework\TestCase;

/** Render section bodies directly, independently of mounting and state transport. */
final class SectionRenderersTest extends TestCase
{
    public function testIdentityDistinguishesUnknownAndEmptyScopesForTheSamePrincipal(): void
    {
        $catalog = new Catalog('en');
        $renderer = new IdentityPanelRenderer($catalog);
        $principal = ['principal' => '<operator>'];
        $unknown = $renderer->render(new StateSnapshot('u', IdentityComponent::NAME, '1', $principal));
        $empty = $renderer->render(new StateSnapshot('e', IdentityComponent::NAME, '1', $principal + ['scopes' => []]));

        self::assertStringContainsString('&lt;operator&gt;', $unknown);
        self::assertStringContainsString($catalog->tr('identity.scopes.unknown'), $unknown);
        self::assertStringContainsString($catalog->tr('identity.scopes.empty'), $empty);
        self::assertNotSame($unknown, $empty);
    }

    public function testRoutesFilterMalformedRowsAndEscapeTheMiddlewareNames(): void
    {
        $html = (new RoutesPanelRenderer(new Catalog('en')))->render(new StateSnapshot('r', RoutesComponent::NAME, '1', [
            'kernel' => true,
            'routes' => [null, ['path' => '/<name>', 'middleware' => ['First', 42, 'Last&']]],
        ]));

        self::assertStringContainsString('/&lt;name&gt;', $html);
        self::assertStringContainsString('<code>First, 42, Last&amp;</code>', $html);
        self::assertSame(1, substr_count($html, '<tr><td>'));
    }

    public function testSettingsMaskTheSecretAndPreserveTheEffectiveRejectedValue(): void
    {
        $html = (new SettingsPanelRenderer(new Catalog('es')))->render(new StateSnapshot('s', SettingsComponent::NAME, '1', [
            'declared' => true,
            'rows' => [
                ['key' => 'secret', 'value' => 'must-stay-private'],
                ['key' => 'route', 'value' => '/admin', 'source' => AdminSettings::SOURCE_REJECTED, 'declared' => '<bad>'],
            ],
        ]));

        self::assertStringNotContainsString('must-stay-private', $html);
        self::assertStringContainsString('admin-settings__secret', $html);
        self::assertStringContainsString('admin-settings__row--rejected', $html);
        self::assertStringContainsString('<code>/admin</code>', $html);
        self::assertStringContainsString('&lt;bad&gt;', $html);
    }

    public function testStackKeepsTheComposeLinkAndNeverUsesASecretDisplayValue(): void
    {
        $settings = AdminSettings::fromConfig(null);
        $renderer = new StackPanelRenderer(new Catalog('en'), $settings);
        $html = $renderer->render(new StateSnapshot('c', StackComponent::NAME, '1', [
            'kernel' => true,
            'services' => [[
                'name' => 'cache&queue', 'state' => 'down', 'ports' => ['80:80'],
                'env' => [['name' => 'KEY', 'source' => ResolvedEnv::SECRET, 'display' => 'must-stay-private']],
            ]],
        ]));

        self::assertStringContainsString($settings->composeUrl(), $html);
        self::assertStringContainsString('docker compose up -d cache&amp;queue', $html);
        self::assertStringContainsString('<code>80:80</code>', $html);
        self::assertStringContainsString('admin-stack__secret', $html);
        self::assertStringNotContainsString('must-stay-private', $html);
    }

    public function testDevToolsCarriesTheLocaleOnlyWhenTheRequestOverrodeIt(): void
    {
        $settings = AdminSettings::fromConfig(null);
        $catalog = new Catalog('es');
        $localized = new DevToolsPanelRenderer($catalog, $settings, 'es');
        $default = new DevToolsPanelRenderer($catalog, $settings);
        $overview = new StateSnapshot('d', DevToolsComponent::NAME, '1', [
            'view' => DevToolsComponent::VIEW_OVERVIEW,
            'available' => true,
            'sessions' => ['rows' => [['id' => 'a&b', 'goal' => '<goal>']]],
        ]);
        $timeline = new StateSnapshot('t', DevToolsComponent::NAME, '1', [
            'view' => DevToolsComponent::VIEW_SESSION,
            'available' => false,
        ]);

        $html = $localized->render($overview);
        self::assertStringContainsString('?session=a%26b&amp;lang=es', $html);
        self::assertStringContainsString('&lt;goal&gt;', $html);
        self::assertStringContainsString('?lang=es', $localized->render($timeline));
        self::assertStringNotContainsString('lang=', $default->render($overview));
        self::assertStringNotContainsString('lang=', $default->render($timeline));
        self::assertStringNotContainsString('data-milpa-state', $html);
    }

    public function testSharedMarkupOnlyEscapesTheRawTextItReceives(): void
    {
        $catalog = new Catalog('en');
        self::assertSame('', PanelHtml::detail(['invalid']));
        self::assertSame('a&b', PanelHtml::detail('a&b'));
        self::assertSame('<code>a&amp;b</code>', PanelHtml::codes($catalog, ['a&b', 42]));
        self::assertSame($catalog->tr('none'), PanelHtml::codes($catalog, null));
        self::assertStringContainsString('<code>a&amp;b</code>', PanelHtml::header('<code>a&amp;b</code>'));
    }
}
