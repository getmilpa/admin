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
 *
 * @phpstan-type CapabilitySnapshot array{
 *     installed: list<array<string, mixed>>, available: list<array<string, mixed>>,
 *     source: string, complete: bool, verified: bool, index_source?: string, registry?: string,
 *     derived_at?: string, age_seconds?: int, fallback_reason?: string, grow?: string,
 *     key_id?: string, signature?: array<string, string>
 * }
 */
final class PluginsSource
{
    public function __construct(private readonly DIContainerInterface $container)
    {
    }

    /**
     * The plugins table plus, when available, the capability catalogue.
     *
     * @return array{registry: bool, installable: bool, plugins: list<array{name: string, version: string, type: string, enabled: bool, source: string, class: string|null}>, capabilities: CapabilitySnapshot|null}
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
     * Take trust only from the runtime. Older answers may describe a complete
     * index without making any statement about its signature.
     *
     * @return CapabilitySnapshot|null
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

        $verified = ($answer['verified'] ?? null) === true;

        return [
            'installed' => self::entries($answer['installed'] ?? null),
            'available' => self::entries($answer['available'] ?? null),
            'source' => \is_string($answer['source'] ?? null) ? $answer['source'] : '',
            'complete' => ($answer['complete'] ?? null) === true,
            'verified' => $verified,
        ] + self::metadataFields($answer, $verified);
    }

    /**
     * @param array<string, mixed> $answer
     *
     * @return array<string, mixed>
     */
    private static function metadataFields(array $answer, bool $verified): array
    {
        $fields = array_intersect_key(array_filter($answer, 'is_string'), array_flip([
            'index_source', 'registry', 'derived_at', 'fallback_reason', 'grow', ...($verified ? ['key_id'] : []),
        ]));
        if (\is_int($answer['age_seconds'] ?? null)) {
            $fields['age_seconds'] = $answer['age_seconds'];
        }
        if ($verified && \is_array($answer['signature'] ?? null)) {
            $fields['signature'] = array_filter($answer['signature'], 'is_string');
        }

        return $fields;
    }

    /**
     * Keep the runtime's per-package provenance and evidence with each entry.
     *
     * @return list<array<string, mixed>>
     */
    private static function entries(mixed $items): array
    {
        return \is_array($items) ? array_values(array_filter($items, 'is_array')) : [];
    }
}
