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

/** Hooks installed only in an isolated test process. All metadata comes from the filesystem. */
final class AdminWireLockProbe
{
    public static bool $deny = false;
    public static int $attempts = 0;
    public static ?\Closure $afterLock = null;
    public static ?\Closure $atJournal = null;
}

namespace Milpa\Admin;

use Milpa\Admin\Tests\Fixtures\AdminWireLockProbe as Probe;

/**
 * @param resource  $stream
 * @param int<0, 7> $operation
 */
function flock($stream, int $operation): bool
{
    if ($operation !== LOCK_SH) {
        return \flock($stream, $operation);
    }
    ++Probe::$attempts;
    if (Probe::$deny || !\flock($stream, $operation)) {
        return false;
    }
    if (Probe::$afterLock !== null) {
        (Probe::$afterLock)();
    }

    return true;
}

/** @return array{dev: int, ino: int, mode: int, uid: int, nlink: int}|false */
function lstat(string $path): array|false
{
    if (basename($path) === 'nonces.json' && Probe::$atJournal !== null) {
        (Probe::$atJournal)();
    }

    return \lstat($path);
}
