<?php

declare(strict_types=1);

namespace Psl\Runtime;

use const PHP_ZTS;

/**
 * Return true if PHP was built with ZTS enabled.
 *
 * @pure
 *
 * @api
 */
function is_thread_safe(): bool
{
    return true === PHP_ZTS;
}
