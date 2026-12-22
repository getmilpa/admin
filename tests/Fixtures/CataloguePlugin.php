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

namespace Milpa\Admin\Tests\Fixtures;

use Milpa\Attributes\PluginMetadata;
use Milpa\Command\CommandProvider;
use Milpa\Command\Operation;
use Milpa\Interfaces\Di\DIContainerInterface;
use Milpa\Interfaces\Plugin\PluginInterface;

/**
 * A booted CommandProvider with no AdminSectionProvider: the case the plugins
 * table used to show as a name and a class, and nothing about its operations.
 */
#[PluginMetadata(version: '0.4.0', author: 'Test', site: 'https://example.test', name: 'Catalogue', type: 'Service')]
final class CataloguePlugin implements PluginInterface, CommandProvider
{
    /** @var list<mixed> */
    public static array $operations = [];

    public function __construct(private readonly DIContainerInterface $container)
    {
    }

    /** @return list<Operation> */
    public function operations(): array
    {
        /** @var list<Operation> $operations */
        $operations = self::$operations;

        return $operations;
    }

    public function boot(): void
    {
    }

    public function install(): void
    {
    }

    public function uninstall(): void
    {
    }

    public function enable(): void
    {
    }

    public function disable(): void
    {
    }
}
