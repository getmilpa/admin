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

namespace Milpa\Admin\Tests\Rendering;

use Milpa\Admin\AdminSettings;
use Milpa\Admin\Components\PluginsComponent;
use Milpa\Admin\Data\CapabilityFilters;
use Milpa\Admin\Data\PluginsSource;
use Milpa\Admin\I18n\Catalog;
use Milpa\Admin\Rendering\AdminHtmlRenderer;
use Milpa\Admin\Rendering\PluginsPanelRenderer;
use Milpa\Admin\Tests\Fixtures\MarketplaceRuntime;
use Milpa\Container\DIContainer;
use Milpa\Live\Security\HmacStateSigner;
use Milpa\Live\Security\SignedXhtmlStateTransferCodec;
use Milpa\Live\Transport\XhtmlStateTransferCodec;
use Milpa\Live\ValueObjects\ComponentContext;
use Milpa\Live\ValueObjects\RenderRequest;
use Milpa\Live\ValueObjects\StateSnapshot;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class PluginsPanelTest extends TestCase
{
    private const INDEX = [
        'complete' => true,
        'verified' => true,
        'key_id' => 'test-issuer',
        'signature' => ['alg' => 'ed25519', 'keyId' => 'test-issuer', 'value' => 'signature-bytes'],
        'derived_at' => '2026-05-12T12:00:00Z',
        'age_seconds' => 90,
        'index_source' => 'milpahq/index@1',
        'registry' => 'https://example.org/index.json',
        'source' => 'verified',
        'installed' => [
            ['package' => 'demo/store', 'id' => 'storage', 'title' => 'Keep data', 'unlocks' => ['db:read']],
        ],
        'available' => [
            [
                'package' => 'demo/weather',
                'title' => 'Pronóstico regional',
                'kind' => 'capability',
                'unlocks' => ['weather today', 'db:read', null, ''],
                'graduated' => 'v1.0',
                'latest' => 'v1.1',
                'provenance' => ['publisher' => 'The Lab', 'repository' => 'https://example.org/weather.git?a=1&b=2'],
                'evidence' => ['greenhouse:decisions/0645', 'public:weather', 0],
                'command' => 'php bin/coa capabilities:enable demo/weather --sign',
            ],
            ['package' => 'demo/tiles', 'kind' => 'theme', 'unlocks' => ['weather', 'map']],
            'garbage',
        ],
    ];

    /** @param array<string, mixed> $catalogue */
    private static function render(array $catalogue, bool $judge = false, string $locale = 'en'): string
    {
        return (new PluginsPanelRenderer(new Catalog($locale), new AdminSettings()))->render(
            new StateSnapshot('p', PluginsComponent::NAME, '1', [
                'installable' => $judge,
                'capabilities' => $catalogue,
            ]),
        );
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testMountReadsTheOptionalRuntimeAndAppliesTheRequestBeforeRendering(): void
    {
        class_alias(MarketplaceRuntime::class, 'Milpa\\AppRuntime\\Support\\Capabilities');
        $source = new PluginsSource(new DIContainer());
        self::assertNull($source->snapshot()['capabilities'], 'a failed answer leaves the rest of the panel available');
        MarketplaceRuntime::$answer = self::INDEX;
        $component = new PluginsComponent($source);
        $context = new ComponentContext('p', locale: 'es', route: '/admin');
        $state = $component->mount(['query' => ['q' => '  PRONÓSTICO ', 'kind' => 'capability', 'unlocks' => 'weather today']], $context);
        $data = $state->data['capabilities'];
        foreach (['complete', 'verified', 'signature', 'derived_at', 'age_seconds', 'key_id', 'registry', 'source', 'index_source'] as $field) {
            self::assertSame(self::INDEX[$field], $data[$field]);
        }
        self::assertSame(['demo/weather'], array_column($data['available'], 'package'));
        self::assertSame([], $data['installed']);
        self::assertSame(['capability', 'theme'], $data['choices']['kind']);
        self::assertSame(['db:read', 'map', 'weather', 'weather today'], $data['choices']['unlocks']);
        self::assertSame('PRONÓSTICO', $data['filters']['q']);
        $codec = new SignedXhtmlStateTransferCodec(new XhtmlStateTransferCodec(), new HmacStateSigner('test-secret-0123456789'), null);
        $renderer = new AdminHtmlRenderer($codec, new Catalog(), new AdminSettings());
        $html = $renderer->render($component, new RenderRequest(context: $context, state: $state))->output;
        self::assertStringContainsString('Índice verificado con Ed25519 · test-issuer', $html);
        self::assertStringContainsString('hace 1 min', $html);
        self::assertStringContainsString('name="lang" value="es"', $html);
        self::assertStringContainsString('value="weather today" selected', $html);
        self::assertStringContainsString('data-kind="capability"', $html);
        self::assertStringContainsString('data-unlocks="[&quot;weather today&quot;,&quot;db:read&quot;]"', $html);
        self::assertStringContainsString('data-search="', $html);
        self::assertStringNotContainsString('demo/tiles', $html);
        self::assertStringNotContainsString('admin-enable', $html);
        self::assertStringNotContainsString('<dialog', $html);

        MarketplaceRuntime::$answer = ['verified' => false, 'fallback_reason' => 'signature_invalid', 'grow' => 'refresh'] + self::INDEX;
        $fallback = $source->snapshot()['capabilities'];
        self::assertFalse($fallback['verified']);
        self::assertArrayNotHasKey('signature', $fallback);
        self::assertArrayNotHasKey('key_id', $fallback);
        self::assertSame('refresh', $fallback['grow']);
        self::assertSame('signature_invalid', $fallback['fallback_reason']);
    }

    public function testVerifiedEntriesDistinguishGraduationFromTheLatestRelease(): void
    {
        $html = self::render(self::INDEX, true);
        self::assertStringContainsString('data-trust="verified"', $html);
        self::assertStringContainsString('Index verified with Ed25519 · test-issuer', $html);
        self::assertStringContainsString('<time datetime="2026-05-12T12:00:00Z">', $html);
        self::assertStringContainsString('1 min ago', $html);
        self::assertStringContainsString('<code>greenhouse:decisions/0645</code>', $html);
        self::assertStringNotContainsString('href="greenhouse:', $html);
        self::assertStringContainsString('href="https://example.org/weather.git?a=1&amp;b=2" rel="noopener noreferrer">Published by The Lab</a>', $html);
        self::assertStringContainsString('Manifest shown: v1.1 · Graduation evidence: v1.0', $html);
        self::assertStringContainsString('aria-label="Review installation"', $html);
        self::assertStringContainsString('value="cancel" class="mui-btn mui-btn--ghost" autofocus', $html);
        self::assertStringContainsString('value="confirm"', $html);
        self::assertStringContainsString('role="status" aria-live="polite"', $html);
        self::assertStringNotContainsString('signature-bytes', $html);
        self::assertStringNotContainsString('window.confirm(', $html);
        self::assertStringNotContainsString('innerHTML', $html);
    }

    public function testFallbackOfflineAndOldRuntimesCannotAcquireABadgeByBeingComplete(): void
    {
        $html = self::render([
            'complete' => true,
            'verified' => false,
            'index_source' => 'https://packagist.org/packages/list.json?type=milpa-capability',
            'fallback_reason' => 'signature_invalid',
        ] + self::INDEX);
        self::assertStringContainsString('Unsigned Packagist index', $html);
        self::assertStringContainsString('<code>signature_invalid</code>', $html);
        self::assertStringNotContainsString('test-issuer', $html);
        self::assertStringContainsString('Unsigned local index', self::render(['complete' => true, 'fallback_reason' => 'unsigned']));
        self::assertStringContainsString('Unverified index', self::render(['complete' => true, 'source' => 'verified']));
        self::assertStringContainsString('Unverified index', self::render(['key_id' => 'someone-else'] + self::INDEX));
        self::assertStringContainsString('Unverified index', self::render(['signature' => null] + self::INDEX));
        self::assertStringContainsString('Unverified index', self::render(['signature' => ['value' => ''] + self::INDEX['signature']] + self::INDEX));
        self::assertStringContainsString('Unverified index', self::render(['signature' => ['extra' => true] + self::INDEX['signature']] + self::INDEX));
        self::assertStringContainsString('Unverified index', self::render(['verified' => 'true'] + self::INDEX));
        $offline = self::render(['complete' => false, 'grow' => 'php bin/coa capabilities:refresh']);
        self::assertStringContainsString('Offline catalogue', $offline);
        self::assertStringContainsString('php bin/coa capabilities:refresh', $offline);
        self::assertStringNotContainsString('Ed25519', $offline);
        self::assertStringContainsString('milpa/auth', $offline);
    }

    public function testStatusIsStrictAndTheCountsPrecedeEveryFilter(): void
    {
        $catalogue = [
            'installed' => [[
                'package' => 'local/service',
                'id' => 'local',
                'latest' => 'v2.0',
                'graduated' => 'v2.0',
                'version' => 'v0.1',
                'graduation_status' => 'ahead',
            ]],
            'available' => [
                ['package' => 'a/one', 'latest' => '1.0', 'graduated' => '1.00', 'kind' => 'theme'],
                ['package' => 'a/two', 'latest' => '1.0', 'graduated' => null, 'graduation_status' => 'current'],
                ['package' => 'a/three', 'latest' => '', 'graduated' => ''],
                ['package' => 'a/four', 'latest' => '1.0', 'graduated' => 1],
                ['package' => 'a/five', 'version' => '1.0'],
                false,
            ],
            'counts' => ['total' => 12, 'current' => 12],
        ];
        $expected = ['total' => 6, 'current' => 1, 'ahead' => 1, 'ungraduated' => 4];
        foreach (['current', 'ahead', 'ungraduated'] as $status) {
            $data = CapabilityFilters::apply($catalogue, ['status' => $status]);
            self::assertSame($expected, $data['counts']);
            self::assertSame($status, $data['filters']['status']);
            $rows = [...$data['installed'], ...$data['available']];
            self::assertCount($expected[$status], $rows);
            self::assertSame([$status], array_unique(array_column($rows, 'graduation_status')));
            $html = self::render($data);
            self::assertStringContainsString('value="' . $status . '" selected', $html);
            self::assertStringContainsString('1 / 6 current versions graduated · 2 / 6 with graduation history', $html);
            self::assertSame($expected[$status], substr_count($html, 'data-status="' . $status . '"'));
        }
        $empty = CapabilityFilters::apply($catalogue, ['status' => 'current', 'kind' => 'theme']);
        self::assertSame([], $empty['installed']);
        self::assertSame([], $empty['available']);
        self::assertSame($expected, $empty['counts']);
        self::assertSame(['current', 'ahead', 'ungraduated'], $empty['choices']['status']);
        foreach ([['current'], true, 'ahead ', 'verified', "\xff"] as $bad) {
            $data = CapabilityFilters::apply($catalogue, ['status' => $bad]);
            self::assertSame('', $data['filters']['status']);
            self::assertCount(5, $data['available']);
        }

        $html = self::render($catalogue, false, 'es');
        self::assertStringContainsString('1 / 6 versiones actuales graduadas · 2 / 6 con historial de graduación', $html);
        self::assertStringContainsString('Manifiesto mostrado: v2.0 · Evidencia de graduación: v2.0', $html);
        self::assertStringContainsString('Las versiones corresponden al índice publicado.', $html);
        self::assertStringNotContainsString('Manifiesto mostrado: v0.1', $html);
        self::assertSame(1, substr_count($html, 'mui-badge--success">Versión actual graduada'));
        self::assertSame(1, substr_count($html, 'mui-badge--warning">Posterior a la graduación'));
        self::assertSame(4, substr_count($html, 'class="mui-badge">Sin evidencia de graduación'));
        self::assertStringContainsString('Estado de graduación', $html);
        self::assertStringContainsString('value="ungraduated">Sin graduación', $html);
    }

    public function testOnlyCanonicalCitationsReachThePublicCards(): void
    {
        $invalid = [
            'greenhouse:decisions/598', 'greenhouse:decisions/00598', "greenhouse:evidence/1192\n",
            'greenhouse:evidence/１２３４', 'greenhouse:other/0598', 'greenhouse:decisions/0598?raw=1',
            'greenhouse:evidence/1192#x', ' greenhouse:evidence/1192', 'greenhouse:decisions/../1192',
            'greenhouse:evidence/1192.html', 'https://example.org', 'greenhouse:evidence/1192" onclick="bad',
        ];
        $html = self::render(['available' => [[
            'package' => 'demo/weather',
            'evidence' => ['greenhouse:decisions/0598', 'greenhouse:evidence/1192', ...$invalid],
        ]]]);
        foreach (['decisions/0598', 'evidence/1192'] as $id) {
            self::assertStringContainsString('<a href="https://milpahq.com/evidence/' . $id . '.html" target="_blank" rel="noopener noreferrer"><code>greenhouse:' . $id . '</code></a>', $html);
        }
        self::assertSame(2, substr_count($html, 'href="https://milpahq.com/evidence/'));
        foreach ($invalid as $value) {
            self::assertStringContainsString('<code>' . htmlspecialchars($value, \ENT_QUOTES, 'UTF-8') . '</code>', $html);
        }
        self::assertStringNotContainsString(' onclick="bad', $html);
    }

    public function testOfflineRowsAndOldLiveStateKeepTheirFiltersWithoutAssumingGraduation(): void
    {
        $old = [
            'filters' => ['kind' => 'theme', 'unlocks' => '', 'q' => ''],
            'choices' => ['kind' => ['theme'], 'unlocks' => []],
            'installed' => [],
            'available' => [['package' => 'demo/map', 'kind' => 'theme', 'version' => 'v1']],
        ];
        $html = self::render($old);
        self::assertStringContainsString('0 / 1 current versions graduated · 0 / 1 with graduation history', $html);
        self::assertStringContainsString('value="theme" selected', $html);
        self::assertStringContainsString('class="mui-badge">No graduation evidence', $html);
        self::assertStringNotContainsString('Manifest shown: v1', $html);
        self::assertStringNotContainsString('mui-badge--success', $html);
        self::assertStringNotContainsString('mui-badge--warning', $html);
    }

    public function testSnapshotAgeUsesTheTimeObservedByTheRuntime(): void
    {
        foreach ([0 => '0 s', 59 => '59 s', 60 => '1 min', 3600 => '1 h', 172800 => '2 d'] as $age => $readout) {
            self::assertStringContainsString($readout . ' ago', self::render(['age_seconds' => $age] + self::INDEX));
        }
        self::assertStringNotContainsString(' ago', self::render(['age_seconds' => -1] + self::INDEX));
        self::assertStringNotContainsString(' ago', self::render(['age_seconds' => null] + self::INDEX));
    }

    public function testFiltersAreLiteralAndApplyToBothGroups(): void
    {
        foreach (['the LAB', '0645', 'V1.1', 'weather today', 'demo/weather'] as $word) {
            $data = CapabilityFilters::apply(self::INDEX, ['q' => $word]);
            self::assertSame(['demo/weather'], array_column($data['available'], 'package'));
            self::assertSame([], $data['installed']);
        }
        $installed = CapabilityFilters::apply(self::INDEX, ['q' => 'storage', 'unlocks' => 'db:read']);
        self::assertSame(['storage'], array_column($installed['installed'], 'id'));
        self::assertSame([], $installed['available']);
        $exact = CapabilityFilters::apply(self::INDEX, ['unlocks' => 'weather']);
        self::assertSame(['demo/tiles'], array_column($exact['available'], 'package'));
        $all = CapabilityFilters::apply(self::INDEX, ['q' => [], 'kind' => 4, 'unlocks' => "\xfe"]);
        self::assertCount(2, $all['available']);
        self::assertCount(1, $all['installed']);
        $html = self::render(CapabilityFilters::apply(self::INDEX, ['kind' => 'theme', 'unlocks' => 'weather today']));
        self::assertStringContainsString('data-empty>No capabilities match these filters.', $html);
        self::assertStringNotContainsString('<tr data-capability=', $html);
        self::assertStringContainsString('method="get"', $html);
        self::assertStringContainsString('href="?lang=en"', $html);
        self::assertStringContainsString('value="theme" selected', $html);
        self::assertStringContainsString('value="weather today" selected', $html);
        self::assertStringContainsString('data-filters', $html);
    }

    /** @return iterable<string, array{string}> */
    public static function unsafeUrls(): iterable
    {
        yield 'script' => ['javascript:alert(1)'];
        yield 'other scheme' => ['http://example.org'];
        yield 'relative' => ['//example.org'];
        yield 'credentials' => ['https://name:pass@example.org'];
        yield 'empty credentials' => ['https://@example.org'];
        yield 'confusable host' => ['https://example.org\\@other.invalid'];
        yield 'control' => ["https://example.org/\nfoo"];
        yield 'attribute' => ['https://example.org/" onmouseover="bad'];
    }

    #[DataProvider('unsafeUrls')]
    public function testUntrustedMetadataAndQueriesStayText(string $url): void
    {
        $payload = '"><img src=x onerror=bad>';
        $row = [
            'package' => 'demo/hostile',
            'title' => '<script>bad()</script>',
            'kind' => $payload,
            'unlocks' => [$payload],
            'command' => $payload,
            'provenance' => ['publisher' => $payload, 'repository' => $url],
            'evidence' => ['</code><svg onload=bad>'],
        ];
        $html = self::render(['available' => [$row], 'grow' => $payload, 'fallback_reason' => $payload], true);
        self::assertStringNotContainsString('href="' . $url, $html);
        self::assertStringNotContainsString('rel="noopener noreferrer"', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('<svg', $html);
        self::assertStringNotContainsString('<script>bad()', $html);
        self::assertStringContainsString('Published by &quot;&gt;&lt;img', $html);
        self::assertStringContainsString('<code>&lt;/code&gt;&lt;svg onload=bad&gt;</code>', $html);
        $query = self::render(CapabilityFilters::apply(self::INDEX, ['q' => $payload, 'kind' => $payload, 'unlocks' => $payload]));
        self::assertStringNotContainsString('<img', $query);
        self::assertStringContainsString('value="&quot;&gt;&lt;img', $query);
    }
}
