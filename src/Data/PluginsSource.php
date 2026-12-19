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

namespace Milpa\Admin\Data;

use Milpa\Command\OperationHttpPolicy;
use Milpa\Attributes\PluginMetadata;
use Milpa\Interfaces\Di\DIContainerInterface;
use Milpa\Plugin\Activation\DeclaredPlugins;
use Milpa\Plugin\Contracts\PluginRecord;
use Milpa\Plugin\Contracts\PluginRegistryInterface;
use Milpa\Runtime\Kernel;

/**
 * What the app knows about its plugins, read from the same places the kernel reads.
 *
 * `DeclaredPlugins` (config/plugins.php, as `ActivePlugins::wire()` left it) says what was declared;
 * `PluginRegistryInterface` (storage/plugins.json) says what was installed or toggled. Both are optional
 * — the panel degrades to "declared only" — and the metadata comes from each class's own
 * `#[PluginMetadata]`, never from a second list. Capabilities come from `milpa/app-runtime` when it is
 * installed, and are simply absent when it is not.
 */
final class PluginsSource
{
    public function __construct(private readonly DIContainerInterface $container)
    {
    }

    /**
     * The plugins table plus, when available, the capability catalogue.
     *
     * @return array{registry: bool, installable: bool, plugins: list<array{name: string, version: string, type: string, enabled: bool, source: string, class: string|null}>, capabilities: array{installed: list<array<string, mixed>>, available: list<array<string, mixed>>, source: string}|null}
     */
    public function snapshot(): array
    {
        $registry = $this->tryGet(PluginRegistryInterface::class);
        $records = $registry instanceof PluginRegistryInterface ? array_column($registry->installed(), null, 'name') : [];
        $rows = [];
        foreach ($this->classes() as $class => $source) {
            $meta = self::metadata($class);
            $name = $meta['name'] ?? self::shortName($class);
            $rows[] = self::plugin($name, $records[$name] ?? null, $source, $class, $meta);
            unset($records[$name]);
        }
        foreach ($records as $record) {
            $rows[] = self::plugin($record->name, $record, 'installed');
        }
        usort($rows, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return [
            'registry' => $registry instanceof PluginRegistryInterface,
            'plugins' => $rows,
            'installable' => $this->tryGet(OperationHttpPolicy::class) instanceof OperationHttpPolicy,
            'capabilities' => $this->capabilities(),
        ];
    }

    /**
     * Declarations take precedence. Direct kernel boots still count in a house
     * that never called ActivePlugins::wire().
     *
     * @return array<string, string> Class to discovery source
     */
    private function classes(): array
    {
        $declared = $this->tryGet(DeclaredPlugins::class);
        $kernel = $this->tryGet(Kernel::class);

        return array_fill_keys($declared instanceof DeclaredPlugins ? $declared->classes : [], 'declared')
            + array_fill_keys($kernel instanceof Kernel ? array_map(static fn (object $plugin): string => $plugin::class, $kernel->plugins()) : [], 'booted');
    }

    /**
     * @param array{name?: string, version?: string, type?: string} $meta
     *
     * @return array{name: string, version: string, type: string, enabled: bool, source: string, class: string|null}
     */
    private static function plugin(string $name, ?PluginRecord $record, string $source, ?string $class = null, array $meta = []): array
    {
        return [
            'name' => $name,
            'version' => $meta['version'] ?? $record->version ?? '',
            'type' => $meta['type'] ?? $record->type ?? '',
            'enabled' => $record->enabled ?? true,
            'source' => $record->source ?? $source,
            'class' => $class,
        ];
    }

    private function tryGet(string $id): ?object
    {
        $service = $this->container->has($id) ? $this->container->get($id) : null;

        return \is_object($service) ? $service : null;
    }

    /**
     * @param class-string|string $class
     *
     * @return array{name?: string, version?: string, type?: string}
     */
    private static function metadata(string $class): array
    {
        $attributes = class_exists($class) ? (new \ReflectionClass($class))->getAttributes(PluginMetadata::class) : [];
        $meta = ($attributes[0] ?? null)?->newInstance();

        return $meta === null ? [] : ['name' => $meta->name, 'version' => $meta->version, 'type' => $meta->type];
    }

    private static function shortName(string $class): string
    {
        $slash = strrpos($class, '\\');

        return $slash === false ? $class : substr($class, $slash + 1);
    }

    /**
     * The capability catalogue of `milpa/app-runtime`, when that package is installed.
     *
     * @codeCoverageIgnore — exercised on cattle; the panel's own suite runs without app-runtime
     *
     * @return array{installed: list<array<string, mixed>>, available: list<array<string, mixed>>, source: string}|null
     */
    private function capabilities(): ?array
    {
        $class = 'Milpa\\AppRuntime\\Support\\Capabilities';
        if (!class_exists($class)) {
            return null;
        }
        try {
            /** @var array<string, mixed> $answer */
            $answer = $class::answer();
        } catch (\Throwable) {
            return null;
        }

        return [
            'installed' => \is_array($answer['installed'] ?? null) ? array_values($answer['installed']) : [],
            'available' => \is_array($answer['available'] ?? null) ? array_values($answer['available']) : [],
            'source' => \is_string($answer['source'] ?? null) ? $answer['source'] : '',
        ];
    }
}
