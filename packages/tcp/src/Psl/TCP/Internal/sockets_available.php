<?php

declare(strict_types=1);

namespace Psl\TCP\Internal;

use function extension_loaded;
use function function_exists;

/**
 * Whether ext-sockets is available, with every function of it that the tcp package calls.
 *
 * The tcp package only suggests the extension: each call into it first checks this guard, and keeps a way to work
 * without it. A function that the `disable_functions` setting removes counts as unavailable, since calling it would
 * fail.
 *
 * @pure
 *
 * @mago-expect analysis:impure-static-variable - The $available is always the same and is considered pure.
 *
 * @internal
 */
function sockets_available(): bool
{
    static $available = null;

    return $available ??=
        extension_loaded('sockets')
        && function_exists('socket_import_stream')
        && function_exists('socket_set_nonblock')
        && function_exists('socket_accept')
        && function_exists('socket_set_option')
        && function_exists('socket_export_stream')
        && function_exists('socket_close');
}
