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
 * Boots cleanly, then throws when the panel re-reads operations(). The kernel
 * collects operations during boot and does not catch, so the throw is armed
 * only after Kernel::boot() returns.
 */
#[PluginMetadata(version: '0.0.1', author: 'Test', site: 'https://example.test', name: 'BrokenOps', type: 'Service')]
final class BrokenOperationsPlugin implements PluginInterface, CommandProvider
{
    public static bool $throw = false;

    public static ?\Throwable $error = null;

    public function __construct(private readonly DIContainerInterface $container)
    {
    }

    /** @return list<Operation> */
    public function operations(): array
    {
        if (self::$throw) {
            throw self::$error ?? new \RuntimeException('operations unavailable');
        }

        return [];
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
