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

/**
 * The request and the browser search the same plain text. Collect the choices
 * from both full groups before dropping rows, so a GET with no matches can
 * still be refined without JavaScript.
 *
 * @internal
 */
final class CapabilityFilters
{
    /** These are the only status values accepted from a request. */
    public const STATUSES = ['current', 'ahead', 'ungraduated'];

    /**
     * Count every valid row once, before any filter. A search that yields no matches must still
     * show how many current versions have evidence in the full catalogue.
     *
     * Return the requested rows, the active filters and the original choices.
     *
     * @param array<string, mixed> $catalogue
     *
     * @return array<string, mixed>
     */
    public static function apply(array $catalogue, mixed $query): array
    {
        $filters = self::filters(\is_array($query) ? $query : []);
        $choices = ['kind' => [], 'unlocks' => [], 'status' => self::STATUSES];
        $counts = ['total' => 0] + array_fill_keys(self::STATUSES, 0);
        foreach (['available', 'installed'] as $group) {
            $items = $catalogue[$group] ?? [];
            $catalogue[$group] = [];
            foreach (\is_array($items) ? $items : [] as $item) {
                if (!\is_array($item)) {
                    continue;
                }
                $row = self::row($item);
                ++$counts['total'];
                ++$counts[$row['graduation_status']];
                $choices['kind'][] = $row['kind'];
                array_push($choices['unlocks'], ...$row['unlocks']);
                if (self::matches($row, $filters)) {
                    $catalogue[$group][] = $row;
                }
            }
        }
        foreach (['kind', 'unlocks'] as $name) {
            $values = $choices[$name];
            $choices[$name] = array_values(array_unique($values));
            sort($choices[$name], \SORT_STRING);
        }

        return compact('filters', 'choices', 'counts') + $catalogue;
    }

    /**
     * Discard malformed query values before serializing the live state.
     *
     * @param array<array-key, mixed> $query
     *
     * @return array<string, string>
     */
    private static function filters(array $query): array
    {
        $filters = [];
        foreach (['q', 'kind', 'unlocks'] as $name) {
            $value = $query[$name] ?? null;
            $filters[$name] = \is_string($value) && mb_check_encoding($value, 'UTF-8') ? trim($value) : '';
        }

        $status = $query['status'] ?? '';
        $filters['status'] = \in_array($status, self::STATUSES, true) ? $status : '';

        return $filters;
    }

    /**
     * Keep labels and identifiers intact, including command names that contain spaces.
     *
     * @param array<string, mixed> $item
     *
     * @return array<string, mixed>
     */
    private static function row(array $item): array
    {
        $text = array_filter($item, 'is_string');
        $kind = ($text['kind'] ?? '') !== '' ? $text['kind'] : 'capability';
        $unlocks = self::strings($item['unlocks'] ?? null);
        $evidence = self::strings($item['evidence'] ?? null);
        $provenance = \is_array($item['provenance'] ?? null) ? array_filter($item['provenance'], 'is_string') : [];
        $fields = array_intersect_key($text, array_flip(['package', 'id', 'title', 'graduated', 'latest']));
        $search = implode(' ', [...$fields, $kind, $provenance['publisher'] ?? '', ...$unlocks, ...$evidence]);

        return ['graduation_status' => self::graduationStatus($text)] + compact('kind', 'unlocks', 'evidence', 'provenance', 'search') + $text;
    }

    /**
     * Compare only the two published strings. An installed version or an offer's fallback
     * version cannot supply the missing manifest or evidence.
     *
     * @param array<string, string> $text
     */
    private static function graduationStatus(array $text): string
    {
        $graduated = $text['graduated'] ?? '';

        return match (true) {
            trim($graduated) === '' => 'ungraduated',
            ($text['latest'] ?? '') === $graduated => 'current',
            default => 'ahead',
        };
    }

    /** @return list<string> */
    private static function strings(mixed $values): array
    {
        return \is_array($values) ? array_values(array_filter($values, static fn (mixed $v): bool => \is_string($v) && $v !== '')) : [];
    }

    /**
     * @param array<string, mixed>  $row
     * @param array<string, string> $filters
     */
    private static function matches(array $row, array $filters): bool
    {
        return ($filters['kind'] === '' || $row['kind'] === $filters['kind'])
            && ($filters['status'] === '' || $row['graduation_status'] === $filters['status'])
            && ($filters['unlocks'] === '' || \in_array($filters['unlocks'], $row['unlocks'], true))
            && ($filters['q'] === '' || mb_stripos($row['search'], $filters['q'], 0, 'UTF-8') !== false);
    }
}
