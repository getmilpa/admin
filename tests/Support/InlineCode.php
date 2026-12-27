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

namespace Milpa\Admin\Tests\Support;

/**
 * What a strict `script-src 'self'; style-src 'self'` refuses in a document, read from its markup.
 *
 * Newer versions of `milpa/live-web` ship a fuller judge of this (`StrictCspMarkup`), but not the oldest one
 * this panel accepts, so the panel's own promise is judged here.
 */
final class InlineCode
{
    private const ATTRIBUTES = '(?:[^>"\']|"[^"]*"|\'[^\']*\')*';

    /** @return list<string> one line per block or attribute a strict policy blocks */
    public static function in(string $html): array
    {
        $found = [];
        // A script or a style is taken whole: what it contains is text, not markup.
        $pattern = '~<!--.*?-->|<(script|style)\b(' . self::ATTRIBUTES . ')>.*?</\1\s*>|<[a-z][^\s/>]*(' . self::ATTRIBUTES . ')>~is';
        preg_match_all($pattern, $html, $tags, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        foreach ($tags as [$tag, $element, $itsAttributes, $attributes]) {
            $attributes = self::attributes($itsAttributes ?? $attributes ?? '');
            $isData = preg_match('~^application/(?:\w+\+)?(?:json|xhtml)$~', $attributes['type'] ?? '') === 1;
            if ($element !== null && !isset($attributes['src']) && !$isData) {
                $found[] = 'an inline <' . strtolower($element) . '>';
            }
            foreach (array_keys($attributes) as $name) {
                if ($name === 'style' || str_starts_with($name, 'on')) {
                    $found[] = $name . '= in ' . substr($tag, 0, 80);
                }
            }
        }

        return $found;
    }

    /** @return array<string, string> lower case name => value */
    private static function attributes(string $text): array
    {
        preg_match_all('~([^\s"\'>/=]+)(?:\s*=\s*(?|"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?~', $text, $pairs, PREG_SET_ORDER);

        return array_combine(array_map(strtolower(...), array_column($pairs, 1)), array_map(static fn (array $pair): string => $pair[2] ?? '', $pairs));
    }
}
