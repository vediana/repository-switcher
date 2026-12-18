<?php

namespace Vediana\RepositorySwitcher;

use InvalidArgumentException;

enum RepositoryStrategy: string
{
    case Eloquent = 'eloquent';
    case QueryBuilder = 'querybuilder';

    public static function normalize(string $strategy): string
    {
        $key = strtolower(trim($strategy));
        if ($key === 'query_builder' || $key === 'query-builder') {
            return self::QueryBuilder->value;
        }

        if (preg_match('/^[a-z][a-z0-9_-]*$/D', $key) !== 1) {
            throw new InvalidArgumentException("Invalid repository strategy: '$strategy'.");
        }

        return $key;
    }
}
