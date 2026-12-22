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

namespace Milpa\Admin\Tests\Data;

use Milpa\Admin\Data\PluginsSource;
use Milpa\Admin\Tests\Fixtures\BrokenOperationsPlugin;
use Milpa\Admin\Tests\Fixtures\CataloguePlugin;
use Milpa\Admin\Tests\Fixtures\ExplosiveOperation;
use Milpa\Admin\Tests\Fixtures\HolaPlugin;
use Milpa\Command\Effect\Authority;
use Milpa\Command\Effect\EffectProfile;
use Milpa\Command\Effect\Externality;
use Milpa\Command\Effect\Mutation;
use Milpa\Command\Effect\Reversibility;
use Milpa\Command\Effect\Subject;
use Milpa\Command\Operation;
use Milpa\Container\DIContainer;
use Milpa\Eventing\EventDispatcher;
use Milpa\Plugin\Activation\DeclaredPlugins;
use Milpa\Runtime\Kernel;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class PluginOperationsSourceTest extends TestCase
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

    public function testBootedCommandProviderRecordsSortedOperationsAsPlainData(): void
    {
        CataloguePlugin::$operations = self::declaredOperations();
        $container = new DIContainer();
        $container->registerService(DeclaredPlugins::class, new DeclaredPlugins([CataloguePlugin::class]));
        $kernel = Kernel::boot([
            'root' => sys_get_temp_dir(),
            'plugins' => [CataloguePlugin::class, HolaPlugin::class],
            'container' => $container,
        ]);
        $container->registerService(Kernel::class, $kernel);

        $snapshot = (new PluginsSource($container))->snapshot();
        $byName = array_column($snapshot['plugins'], null, 'name');

        self::assertArrayHasKey('registry', $snapshot);
        self::assertArrayHasKey('plugins', $snapshot);
        self::assertArrayHasKey('installable', $snapshot);
        self::assertArrayHasKey('capabilities', $snapshot);
        self::assertSame('declared', $byName['Catalogue']['source']);
        self::assertArrayNotHasKey('operations', $byName['Hola'], 'a plugin that is not a CommandProvider has no catalogue');
        self::assertArrayNotHasKey('operations_error', $byName['Hola']);
        self::assertArrayNotHasKey('operations_error', $byName['Catalogue']);

        $operations = $byName['Catalogue']['operations'];
        self::assertSame(['alpha.read', 'mid.bare', 'zeta.write'], array_column($operations, 'name'));

        $read = $operations[0];
        self::assertSame('List notes', $read['description']);
        self::assertFalse($read['mutating']);
        self::assertSame(['cli', 'http'], $read['surfaces']);
        self::assertSame(['notes:read'], $read['scopes']);
        self::assertSame([
            'mutation' => 'none',
            'externality' => 'none',
            'reversibility' => 'not_applicable',
            'authority' => 'read',
            'subject' => 'none',
        ], $read['effects']);
        self::assertSame([
            ['name' => 'query', 'type' => 'string', 'required' => true, 'description' => 'Filter text'],
            ['name' => 'limit', 'type' => 'integer', 'required' => false, 'description' => ''],
            ['name' => 'flag', 'type' => 'string|null', 'required' => false, 'description' => 'Tri-state'],
            ['name' => 'note', 'type' => '', 'required' => false, 'description' => ''],
        ], $read['inputs']);

        $bare = $operations[1];
        self::assertSame([], $bare['surfaces'], 'a null surface list is stored as no named subset');
        self::assertSame([], $bare['scopes']);
        self::assertSame([], $bare['inputs'], 'a schema with no properties degrades to no inputs');
        self::assertSame('unknown', $bare['effects']['mutation']);
        self::assertSame('unknown', $bare['effects']['subject']);

        $write = $operations[2];
        self::assertTrue($write['mutating']);
        self::assertSame(['cli', 'mcp'], $write['surfaces']);
        self::assertSame(['notes:write', 'notes:admin'], $write['scopes']);
        self::assertSame([
            'mutation' => 'persistent',
            'externality' => 'same_principal',
            'reversibility' => 'manual_recovery',
            'authority' => 'write_as_user',
            'subject' => 'data',
        ], $write['effects']);
        self::assertSame([
            ['name' => 'body', 'type' => 'string', 'required' => true, 'description' => 'Note body'],
            ['name' => 'title', 'type' => 'string', 'required' => false, 'description' => 'Optional title'],
        ], $write['inputs']);

        $json = json_encode($snapshot, \JSON_THROW_ON_ERROR);
        self::assertIsString($json);
        self::assertStringNotContainsString('handler', $json);
        self::assertStringNotContainsString('Closure', $json);
        $decoded = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame($operations, $decoded['plugins'][array_search('Catalogue', array_column($decoded['plugins'], 'name'), true)]['operations']);
    }

    public function testMissingSchemaAndNonOperationItemsDegradeWithoutCrashing(): void
    {
        CataloguePlugin::$operations = [
            new \stdClass(),
            new Operation(
                name: 'plain.ping',
                description: 'Ping',
                handler: static fn (): string => 'pong',
                inputSchema: null,
            ),
            new Operation(
                name: 'odd.schema',
                description: 'Odd',
                handler: static fn (): null => null,
                inputSchema: ['properties' => 'nope', 'required' => 'query'],
                scopes: ['keep', 4, ''],
                surfaces: ['cli', 9, ''],
            ),
        ];
        $container = self::booted([CataloguePlugin::class]);

        $row = array_column((new PluginsSource($container))->snapshot()['plugins'], null, 'name')['Catalogue'];

        self::assertSame(['odd.schema', 'plain.ping'], array_column($row['operations'], 'name'));
        self::assertSame([], $row['operations'][0]['inputs']);
        self::assertSame(['cli'], $row['operations'][0]['surfaces']);
        self::assertSame(['keep'], $row['operations'][0]['scopes']);
        self::assertSame([], $row['operations'][1]['inputs']);
        self::assertArrayNotHasKey('operations_error', $row);
    }

    public function testAThrowingProviderMarksThatPluginAndLeavesTheRest(): void
    {
        CataloguePlugin::$operations = self::declaredOperations();
        $container = self::booted([CataloguePlugin::class, BrokenOperationsPlugin::class, HolaPlugin::class]);
        BrokenOperationsPlugin::$throw = true;
        BrokenOperationsPlugin::$error = new \RuntimeException(
            "failed reading /home/example/plugin.php and C:\\Users\\example\\plugin.php",
        );

        $snapshot = (new PluginsSource($container))->snapshot();
        $byName = array_column($snapshot['plugins'], null, 'name');

        self::assertSame([], $byName['BrokenOps']['operations']);
        self::assertSame('RuntimeException: failed reading [path] and [path]', $byName['BrokenOps']['operations_error']);
        self::assertStringNotContainsString('/home/', $byName['BrokenOps']['operations_error']);
        self::assertStringNotContainsString('Users', $byName['BrokenOps']['operations_error']);
        self::assertCount(3, $byName['Catalogue']['operations']);
        self::assertArrayNotHasKey('operations', $byName['Hola']);
        self::assertSame(['BrokenOps', 'Catalogue', 'Hola'], array_keys($byName));
    }

    public function testAnEmptyExceptionMessageKeepsTheClassAndALongMessageIsBounded(): void
    {
        $container = self::booted([BrokenOperationsPlugin::class]);
        BrokenOperationsPlugin::$throw = true;
        BrokenOperationsPlugin::$error = new \RuntimeException('');

        $row = array_column((new PluginsSource($container))->snapshot()['plugins'], null, 'name')['BrokenOps'];
        self::assertSame('RuntimeException', $row['operations_error']);

        BrokenOperationsPlugin::$error = new \RuntimeException(str_repeat('a', 240));
        $long = array_column((new PluginsSource($container))->snapshot()['plugins'], null, 'name')['BrokenOps'];
        self::assertSame('RuntimeException: ' . str_repeat('a', 180), $long['operations_error']);
    }

    public function testOneUnreadableOperationKeepsTheOthersAndMarksThePlugin(): void
    {
        CataloguePlugin::$operations = [
            new ExplosiveOperation(),
            new Operation(
                name: 'kept.read',
                description: 'Still visible',
                handler: static fn (): null => null,
                effects: EffectProfile::readOnly(),
            ),
        ];
        $container = self::booted([CataloguePlugin::class]);

        $row = array_column((new PluginsSource($container))->snapshot()['plugins'], null, 'name')['Catalogue'];

        self::assertSame(['kept.read'], array_column($row['operations'], 'name'));
        self::assertSame('RuntimeException: ceiling at [path]', $row['operations_error']);
        self::assertStringNotContainsString('/home/', json_encode($row, \JSON_THROW_ON_ERROR));
    }

    public function testAVetoedCommandProviderIsNotCatalogued(): void
    {
        CataloguePlugin::$operations = self::declaredOperations();
        $dispatcher = new EventDispatcher(new NullLogger());
        $dispatcher->subscribe('plugin.booting', static function (string $event, array $payload): void {
            if (($payload['event']->pluginName ?? null) === 'Catalogue') {
                $payload['slot']->stop();
            }
        });
        $container = new DIContainer();
        $kernel = Kernel::boot([
            'root' => sys_get_temp_dir(),
            'plugins' => [CataloguePlugin::class, HolaPlugin::class],
            'container' => $container,
            'dispatcher' => $dispatcher,
        ]);
        $container->registerService(Kernel::class, $kernel);
        self::assertNotContains('Catalogue', $kernel->bootedPluginNames());

        $byName = array_column((new PluginsSource($container))->snapshot()['plugins'], null, 'name');

        self::assertArrayHasKey('Catalogue', $byName, 'the vetoed plugin is still a configured class');
        self::assertArrayNotHasKey('operations', $byName['Catalogue']);
        self::assertArrayNotHasKey('operations', $byName['Hola']);
    }

    /**
     * @param list<class-string> $plugins
     */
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

    /** @return list<Operation> */
    private static function declaredOperations(): array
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
                    'required' => ['query', 1],
                    'properties' => [
                        'query' => ['type' => 'string', 'description' => 'Filter text'],
                        'limit' => ['type' => 'integer', 'description' => 4],
                        'flag' => ['type' => ['string', 'null', 7], 'description' => 'Tri-state'],
                        'note' => 'ignored',
                        '' => ['type' => 'string'],
                        0 => ['type' => 'string'],
                    ],
                ],
                mutating: false,
                scopes: ['notes:read'],
                surfaces: ['cli', 'http'],
                effects: EffectProfile::readOnly(),
            ),
            new Operation(
                name: 'mid.bare',
                description: 'Ping',
                handler: static fn (): string => 'pong',
                inputSchema: ['type' => 'object'],
                mutating: false,
            ),
        ];
    }
}
