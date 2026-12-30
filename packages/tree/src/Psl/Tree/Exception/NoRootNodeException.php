<?php

declare(strict_types=1);

namespace Psl\Tree\Exception;

use Psl\Exception\InvalidArgumentException as PslInvalidArgumentException;

/**
 * @api
 */
final class NoRootNodeException extends PslInvalidArgumentException implements ExceptionInterface
{
    /**
     * @psalm-mutation-free
     */
    public function __construct()
    {
        parent::__construct('No root item found. At least one item must have parent_id = null.');
    }
}
