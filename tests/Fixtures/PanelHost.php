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

use Milpa\Command\Operation;

/** The two optional providers and the application root, only in the isolated route tests. */
final class PanelHost
{
    public static string $root;

    /** @var list<Operation> */
    public static array $commands = [];

    public static function raizDeLaApp(): string
    {
        return self::$root;
    }

    /** @return list<Operation> */
    public function operations(): array
    {
        return self::$commands;
    }
}
