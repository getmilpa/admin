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

/** A process-local stand-in for the optional app-runtime entry point. */
final class MarketplaceRuntime
{
    /** @var array<string, mixed>|null */
    public static ?array $answer = null;

    /** @return array<string, mixed> */
    public static function answer(): array
    {
        return self::$answer ?? throw new \RuntimeException('unavailable');
    }
}
