<?php

namespace Vediana\RepositorySwitcher;

use InvalidArgumentException;

final readonly class Sort
{
    /** @var 'asc'|'desc' */
    public string $direction;

    public function __construct(public string $field, string $direction = 'asc')
    {
        $direction = strtolower($direction);
        if ($direction !== 'asc' && $direction !== 'desc') {
            throw new InvalidArgumentException('Sort direction must be asc or desc.');
        }

        $this->direction = $direction;
    }
}
