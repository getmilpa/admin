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
use Milpa\Admin\Data\PluginsSource;
use Milpa\Admin\I18n\Catalog;
use Milpa\Admin\Rendering\PluginOperationsRenderer;
use Milpa\Admin\Rendering\PluginsPanelRenderer;
use Milpa\Admin\Tests\Fixtures\BrokenOperationsPlugin;
use Milpa\Admin\Tests\Fixtures\CataloguePlugin;
use Milpa\Admin\Tests\Fixtures\HolaPlugin;
use Milpa\Command\Effect\Authority;
use Milpa\Command\Effect\EffectProfile;
use Milpa\Command\Effect\Externality;
use Milpa\Command\Effect\Mutation;
use Milpa\Command\Effect\Reversibility;
use Milpa\Command\Effect\Subject;
use Milpa\Command\Operation;
use Milpa\Container\DIContainer;
use Milpa\Live\ValueObjects\StateSnapshot;
use Milpa\Runtime\Kernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PluginOperationsCatalogueTest extends TestCase
{
    protected function setUp(): void
    {
        CataloguePlugin::$operations = [];
        BrokenOperationsPlugin::$throw = false;
        BrokenOperationsPlugin::$error = null;
    }

    protected function tearDown(): void
    {
        CataloguePlugin::$operations = [];
        BrokenOperationsPlugin::$throw = false;
        BrokenOperationsPlugin::$error = null;
    }

    /** @return iterable<string, array{string, string, string, string, string, string, string}> */
    public static function locales(): iterable
    {
        yield 'English' => [
            'en',
            'Declared operations',
            'Read-only catalogue. Nothing here runs an operation.',
            'Read',
            'Mutating',
            'cli and http',
            'query (string, required) — Filter text',
        ];
        yield 'Spanish' => [
            'es',
            'Operaciones declaradas',
            'Catálogo de sólo lectura. Nada aquí ejecuta una operación.',
            'Lectura',
            'Mutación',
            'cli y http',
            'query (string, obligatoria) — Filter text',
        ];
    }

    #[DataProvider('locales')]
    public function testCommandProviderOperationsRenderInBothLocales(
        string $locale,
        string $heading,
        string $readonly,
        string $read,
        string $mutating,
        string $surfaces,
        string $requiredInput,
    ): void {
        CataloguePlugin::$operations = self::catalogueOperations();
        $html = self::panel(self::booted([CataloguePlugin::class, HolaPlugin::class]), $locale);
        $section = self::operationsSection($html);

        self::assertStringContainsString($heading, $section);
        self::assertStringContainsString($readonly, $section);
        self::assertStringContainsString('class="mui-disclosure', $section);
        self::assertStringContainsString('Catalogue', $section);
        self::assertStringContainsString('<code>alpha.read</code>', $section);
        self::assertStringContainsString('<code>zeta.write</code>', $section);
        self::assertLessThan(
            (int) strpos($section, '<code>zeta.write</code>'),
            (int) strpos($section, '<code>alpha.read</code>'),
            'operations render in name order',
        );
        self::assertStringContainsString('List notes', $section);
        self::assertStringContainsString('Store a note', $section);
        self::assertStringContainsString('>' . $read . '</span>', $section);
        self::assertStringContainsString('>' . $mutating . '</span>', $section);
        self::assertStringContainsString($surfaces, $section);
        self::assertStringContainsString($locale === 'es' ? 'notes:write y notes:admin' : 'notes:write and notes:admin', $section);
        self::assertStringContainsString($requiredInput, $section);
        self::assertStringContainsString(
            $locale === 'es'
                ? 'mutación none · externalidad none · reversibilidad not_applicable · autoridad read · sujeto none'
                : 'mutation none · externality none · reversibility not_applicable · authority read · subject none',
            $section,
        );
        self::assertStringContainsString(
            $locale === 'es'
                ? 'mutación persistent · externalidad same_principal · reversibilidad manual_recovery · autoridad write_as_user · sujeto data'
                : 'mutation persistent · externality same_principal · reversibility manual_recovery · authority write_as_user · subject data',
            $section,
        );
        self::assertStringContainsString('body (string, ' . ($locale === 'es' ? 'obligatoria' : 'required') . ') — Note body', $section);
        self::assertStringContainsString('title (string, ' . ($locale === 'es' ? 'opcional' : 'optional') . ') — Optional title', $section);
        self::assertStringContainsString('limit (integer, ' . ($locale === 'es' ? 'opcional' : 'optional') . ')', $section);
        self::assertStringNotContainsString('>Hola<', $section, 'a plugin that is not a CommandProvider has no operations disclosure');
        self::assertStringContainsString('Hola', $html, 'the plugins table still names the other plugin');
        self::assertStringNotContainsString('<form', $section);
        self::assertStringNotContainsString('<button', $section);
        self::assertStringNotContainsString('<script', $section);
        self::assertStringNotContainsString('<input', $section);
    }

    public function testAPluginThatIsNotACommandProviderRendersNoOperationsSection(): void
    {
        $html = self::panel(self::booted([HolaPlugin::class]), 'en');

        self::assertStringContainsString('Hola', $html);
        self::assertStringNotContainsString('admin-operations', $html);
        self::assertStringNotContainsString('Declared operations', $html);
        self::assertStringNotContainsString('operations_error', $html);
    }

    public function testAThrowingProviderRendersASafeNoticeAndKeepsOtherPlugins(): void
    {
        CataloguePlugin::$operations = self::catalogueOperations();
        $container = self::booted([CataloguePlugin::class, BrokenOperationsPlugin::class, HolaPlugin::class]);
        BrokenOperationsPlugin::$throw = true;
        BrokenOperationsPlugin::$error = new \RuntimeException(
            'failed reading /home/example/plugin.php and C:\\Users\\example\\plugin.php',
        );

        $html = self::panel($container, 'en');
        $section = self::operationsSection($html);

        self::assertStringContainsString('Hola', $html);
        self::assertStringContainsString('<code>alpha.read</code>', $section);
        self::assertStringContainsString('BrokenOps', $section);
        self::assertStringContainsString('Operations could not be read: RuntimeException: failed reading [path] and [path]', $section);
        self::assertStringNotContainsString('/home/', $html);
        self::assertStringNotContainsString('Users', $section);
        self::assertStringNotContainsString('plugin.php', $section);
        self::assertStringNotContainsString('<form', $section);
        self::assertStringNotContainsString('<button', $section);

        $spanish = self::operationsSection(self::panel($container, 'es'));
        self::assertStringContainsString('No se pudieron leer las operaciones: RuntimeException: failed reading [path] and [path]', $spanish);
    }

    public function testHostileOperationTextIsEscaped(): void
    {
        CataloguePlugin::$operations = [
            new Operation(
                name: '<script>alert(1)</script>',
                description: '<img src=x onerror=bad>',
                handler: static fn (): null => null,
                inputSchema: [
                    'type' => 'object',
                    'required' => ['<b>id</b>'],
                    'properties' => [
                        '<b>id</b>' => [
                            'type' => 'string"><svg',
                            'description' => '</td><script>bad()</script>',
                        ],
                    ],
                ],
                scopes: ['"><svg onload=bad>'],
                surfaces: ['<iframe src=javascript:bad>'],
                effects: EffectProfile::readOnly(),
            ),
        ];
        $html = self::panel(self::booted([CataloguePlugin::class]), 'en');
        $section = self::operationsSection($html);

        self::assertStringNotContainsString('<script>alert(1)</script>', $section);
        self::assertStringNotContainsString('<img src=x', $section);
        self::assertStringNotContainsString('<svg', $section);
        self::assertStringNotContainsString('<iframe', $section);
        self::assertStringNotContainsString('<script>bad()</script>', $section);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $section);
        self::assertStringContainsString('&lt;img src=x onerror=bad&gt;', $section);
        self::assertStringContainsString('&quot;&gt;&lt;svg onload=bad&gt;', $section);
        self::assertStringContainsString('&lt;iframe src=javascript:bad&gt;', $section);
        self::assertStringContainsString('&lt;b&gt;id&lt;/b&gt; (string&quot;&gt;&lt;svg, required) — &lt;/td&gt;&lt;script&gt;bad()&lt;/script&gt;', $section);
    }

    public function testOperationsMarkupContainsNoMutationControls(): void
    {
        CataloguePlugin::$operations = self::catalogueOperations();
        $section = self::operationsSection(self::panel(self::booted([CataloguePlugin::class]), 'en', true));

        self::assertStringNotContainsString('<form', $section);
        self::assertStringNotContainsString('<button', $section);
        self::assertStringNotContainsString('<script', $section);
        self::assertStringNotContainsString('type="submit"', $section);
        self::assertStringNotContainsString('formaction', $section);
        self::assertStringNotContainsString('onclick', $section);
        self::assertStringNotContainsString('capabilities/enable', $section);
    }

    public function testMalformedCatalogueRowsDegradeWithoutInventingControls(): void
    {
        $html = (new PluginOperationsRenderer(new Catalog()))->render([
            ['name' => 'Plain'],
            [
                'name' => '<em>Odd</em>',
                'operations' => 'nope',
                'operations_error' => ['not', 'a', 'string'],
            ],
            [
                'name' => 'Partial',
                'operations' => [
                    'skip',
                    [
                        'name' => '<i>x</i>',
                        'description' => '',
                        'mutating' => 'yes',
                        'surfaces' => [],
                        'scopes' => [],
                        'effects' => 'nope',
                        'inputs' => [],
                    ],
                    [
                        'name' => 'partial.inputs',
                        'description' => 'Partial',
                        'mutating' => false,
                        'surfaces' => ['cli'],
                        'scopes' => ['keep'],
                        'effects' => ['mutation' => ''],
                        'inputs' => [
                            'skip',
                            ['name' => 4, 'type' => ['string'], 'description' => null, 'required' => 1],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Failed',
                'operations' => [],
                'operations_error' => '<script>bad()</script>',
            ],
        ]);

        self::assertStringContainsString('class="mui-disclosure', $html);
        self::assertStringContainsString('&lt;em&gt;Odd&lt;/em&gt;', $html);
        self::assertStringContainsString('This plugin declares no operations.', $html);
        self::assertStringContainsString('&lt;i&gt;x&lt;/i&gt;', $html);
        self::assertStringContainsString('Every surface', $html);
        self::assertStringContainsString('>—<', $html);
        self::assertStringContainsString('Operations could not be read: &lt;script&gt;bad()&lt;/script&gt;', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('<form', $html);
        self::assertStringNotContainsString('<button', $html);
        self::assertStringNotContainsString('Plain', $html);
    }

    public function testAnEmptyProviderStillShowsTheDisclosure(): void
    {
        $html = self::operationsSection(self::panel(self::booted([CataloguePlugin::class]), 'es'));

        self::assertStringContainsString('Catalogue', $html);
        self::assertStringContainsString('Este plugin no declara operaciones.', $html);
        self::assertStringContainsString('operaciones', $html);
    }

    /** @param list<class-string> $plugins */
    private static function booted(array $plugins): DIContainer
    {
        $container = new DIContainer();
        $kernel = Kernel::boot([
            'root' => sys_get_temp_dir(),
            'plugins' => $plugins,
            'container' => $container,
        ]);
        $container->registerService(Kernel::class, $kernel);

        return $container;
    }

    private static function panel(DIContainer $container, string $locale, bool $installable = false): string
    {
        $data = (new PluginsSource($container))->snapshot();
        $data['installable'] = $installable;

        return (new PluginsPanelRenderer(new Catalog($locale), new AdminSettings()))->render(
            new StateSnapshot('p', PluginsComponent::NAME, '1', $data),
        );
    }

    private static function operationsSection(string $html): string
    {
        $start = strpos($html, '<section class="admin-operations">');
        self::assertNotFalse($start, 'the operations catalogue is rendered');
        $end = strpos($html, '</section>', $start);
        self::assertNotFalse($end);

        return substr($html, $start, $end - $start);
    }

    /** @return list<Operation> */
    private static function catalogueOperations(): array
    {
        return [
            new Operation(
                name: 'zeta.write',
                description: 'Store a note',
                handler: static fn (array $input): array => $input,
                inputSchema: [
                    'type' => 'object',
                    'required' => ['body'],
                    'properties' => [
                        'body' => ['type' => 'string', 'description' => 'Note body'],
                        'title' => ['type' => 'string', 'description' => 'Optional title'],
                    ],
                ],
                mutating: true,
                scopes: ['notes:write', 'notes:admin'],
                surfaces: ['cli', 'mcp'],
                effects: new EffectProfile(
                    Mutation::Persistent,
                    Externality::SamePrincipal,
                    Reversibility::ManualRecovery,
                    Authority::WriteAsUser,
                    subject: Subject::Data,
                ),
            ),
            new Operation(
                name: 'alpha.read',
                description: 'List notes',
                handler: static fn (): array => [],
                inputSchema: [
                    'type' => 'object',
                    'required' => ['query'],
                    'properties' => [
                        'query' => ['type' => 'string', 'description' => 'Filter text'],
                        'limit' => ['type' => 'integer', 'description' => 'Max rows'],
                    ],
                ],
                mutating: false,
                scopes: ['notes:read'],
                surfaces: ['cli', 'http'],
                effects: EffectProfile::readOnly(),
            ),
        ];
    }
}
