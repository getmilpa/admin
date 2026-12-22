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

use Milpa\Command\CommandProvider;
use Milpa\Command\Operation;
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
 * @phpstan-type OperationInput array{name: string, type: string, required: bool, description: string}
 * @phpstan-type OperationEffects array{mutation: string, externality: string, reversibility: string, authority: string, subject: string}
 * @phpstan-type OperationRow array{name: string, description: string, mutating: bool, surfaces: list<string>, scopes: list<string>, effects: OperationEffects, inputs: list<OperationInput>}
 * @phpstan-type PluginRow array{name: string, version: string, type: string, enabled: bool, source: string, class: string|null, operations?: list<OperationRow>, operations_error?: string}
 */
final class PluginsSource
{
    public function __construct(private readonly DIContainerInterface $container)
    {
    }

    /**
     * The plugins table plus, when available, the capability catalogue.
     *
     * @return array{registry: bool, installable: bool, plugins: list<PluginRow>, capabilities: CapabilitySnapshot|null}
     */
    public function snapshot(): array
    {
        $registry = $this->tryGet(PluginRegistryInterface::class);
        $records = $registry instanceof PluginRegistryInterface ? array_column($registry->installed(), null, 'name') : [];
        $booted = $this->bootedByClass();
        $rows = [];
        foreach ($this->classes() as $class => $source) {
            $meta = self::metadata($class);
            $name = $meta['name'] ?? self::shortName($class);
            $rows[] = self::withOperations(
                self::plugin($name, $records[$name] ?? null, $source, $class, $meta),
                $booted[$class] ?? null,
            );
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
     * Booted instances keyed by class. `Kernel::plugins()` also carries plugins a
     * `plugin.booting` listener vetoed; those never ran `boot()`, so their operations
     * are not part of the live command table and stay out of the catalogue.
     *
     * @return array<class-string, object>
     */
    private function bootedByClass(): array
    {
        $kernel = $this->tryGet(Kernel::class);
        if (!$kernel instanceof Kernel) {
            return [];
        }

        $names = $kernel->bootedPluginNames();
        $byClass = [];
        foreach ($kernel->plugins() as $plugin) {
            $meta = self::metadata($plugin::class);
            if (!isset($meta['name']) || !\in_array($meta['name'], $names, true)) {
                continue;
            }
            $byClass[$plugin::class] = $plugin;
        }

        return $byClass;
    }

    /**
     * A CommandProvider is read here, never invoked. A throw stays on that row.
     *
     * @param array{name: string, version: string, type: string, enabled: bool, source: string, class: string|null} $row
     *
     * @return PluginRow
     */
    private static function withOperations(array $row, ?object $plugin): array
    {
        if (!$plugin instanceof CommandProvider) {
            return $row;
        }

        try {
            $declared = $plugin->operations();
        } catch (\Throwable $error) {
            $row['operations'] = [];
            $row['operations_error'] = self::safeReason($error);

            return $row;
        }

        $operations = [];
        $failed = null;
        foreach ($declared as $operation) {
            if (!$operation instanceof Operation) {
                continue;
            }
            try {
                $operations[] = self::operation($operation);
            } catch (\Throwable $error) {
                $failed = $error;
            }
        }
        usort($operations, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
        $row['operations'] = $operations;
        if ($failed instanceof \Throwable) {
            $row['operations_error'] = self::safeReason($failed);
        }

        return $row;
    }

    /**
     * Plain data only: the handler and any closure stay out of the snapshot.
     *
     * @return OperationRow
     */
    private static function operation(Operation $operation): array
    {
        $ceiling = $operation->effectCeiling();

        return [
            'name' => $operation->name,
            'description' => $operation->description,
            'mutating' => $operation->mutating,
            'surfaces' => self::texts($operation->surfaces),
            'scopes' => self::texts($operation->scopes),
            'effects' => [
                'mutation' => $ceiling->mutation->value,
                'externality' => $ceiling->externality->value,
                'reversibility' => $ceiling->reversibility->value,
                'authority' => $ceiling->authority->value,
                'subject' => $ceiling->subject->value,
            ],
            'inputs' => self::inputs($operation->inputSchema),
        ];
    }

    /**
     * A missing or non-array schema degrades to no inputs. Property order is the schema's.
     *
     * @return list<OperationInput>
     */
    private static function inputs(mixed $schema): array
    {
        if (!\is_array($schema)) {
            return [];
        }
        $properties = $schema['properties'] ?? null;
        if (!\is_array($properties)) {
            return [];
        }
        $required = [];
        if (\is_array($schema['required'] ?? null)) {
            foreach ($schema['required'] as $name) {
                if (\is_string($name) && $name !== '') {
                    $required[$name] = true;
                }
            }
        }

        $inputs = [];
        foreach ($properties as $name => $spec) {
            if (!\is_string($name) || $name === '') {
                continue;
            }
            $fields = \is_array($spec) ? $spec : [];
            $inputs[] = [
                'name' => $name,
                'type' => self::typeName($fields['type'] ?? null),
                'required' => isset($required[$name]),
                'description' => \is_string($fields['description'] ?? null) ? $fields['description'] : '',
            ];
        }

        return $inputs;
    }

    /** A JSON-Schema type is a string, or a list of strings joined for display. */
    private static function typeName(mixed $type): string
    {
        if (\is_string($type)) {
            return $type;
        }
        if (!\is_array($type)) {
            return '';
        }

        return implode('|', self::texts($type));
    }

    /**
     * @return list<string>
     */
    private static function texts(mixed $items): array
    {
        if (!\is_array($items)) {
            return [];
        }
        $texts = [];
        foreach ($items as $item) {
            if (\is_string($item) && $item !== '') {
                $texts[] = $item;
            }
        }

        return $texts;
    }

    /**
     * The class and a path-free message. The exception file, line and trace stay out:
     * those are filesystem facts, not a reason the operator can act on.
     */
    private static function safeReason(\Throwable $error): string
    {
        $class = self::safeClass($error);
        $message = self::redact($error->getMessage());
        if ($message === '') {
            return $class;
        }
        if (mb_strlen($message) > 180) {
            $message = mb_substr($message, 0, 180);
        }

        return $class . ': ' . $message;
    }

    /** An anonymous class name can carry a path; anything that is not an identifier is dropped. */
    private static function safeClass(\Throwable $error): string
    {
        $class = $error::class;
        $slash = strrpos($class, '\\');
        $short = $slash === false ? $class : substr($class, $slash + 1);

        return $short !== '' && preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $short) === 1 ? $short : 'Throwable';
    }

    /**
     * Absolute paths are replaced, including Windows paths after slash normalisation.
     * A message that still looks like a home path is dropped entirely.
     */
    private static function redact(string $message): string
    {
        $normalized = str_replace('\\', '/', $message);
        $redacted = preg_replace(
            '#(?:[A-Za-z]:/[\w./-]*|(?<![A-Za-z0-9._-])/(?:[\w.-]+/)+[\w.-]+|~/(?:[\w.-]+/)*[\w.-]+)#',
            '[path]',
            $normalized,
        );
        $redacted = trim(preg_replace('/\s+/u', ' ', $redacted ?? '') ?? '');
        if ($redacted === '' || preg_match('~(?:/home/|/Users/|/workspace/|[A-Za-z]:/)~i', $redacted) === 1) {
            return '';
        }

        return $redacted;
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
