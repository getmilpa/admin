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

use Milpa\Command\Effect\EffectProfile;
use Milpa\Command\Operation;

/**
 * An operation whose ceiling cannot be read. The catalogue must keep the
 * operations it could serialize and mark the plugin, not crash the panel.
 */
readonly class ExplosiveOperation extends Operation
{
    public function __construct()
    {
        parent::__construct(
            name: 'boom.op',
            description: 'ceiling cannot be read',
            handler: static fn (): null => null,
        );
    }

    public function effectCeiling(): EffectProfile
    {
        throw new \RuntimeException('ceiling at /home/example/ceiling.php');
    }
}
