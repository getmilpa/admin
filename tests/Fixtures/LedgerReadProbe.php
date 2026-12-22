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

/** Install only in a separate test process. Forward every read to the real descriptor. */
final class LedgerReadProbe
{
    public static ?\Closure $afterLine = null;
}

namespace Milpa\Admin\Data;

use Milpa\Admin\Tests\Fixtures\LedgerReadProbe;

/** @param resource $stream */
function stream_get_line($stream, int $length, string $ending): string|false
{
    $line = \stream_get_line($stream, $length, $ending);
    $check = LedgerReadProbe::$afterLine;
    LedgerReadProbe::$afterLine = null;
    $check?->__invoke();

    return $line;
}
