<?php

namespace Vediana\RepositorySwitcher;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;

abstract class QueryBuilderRepository extends DatabaseRepository
{
    public function __construct(private readonly Connection $connection) {}

    abstract protected function table(): string;

    protected function newQuery(): Builder
    {
        return $this->connection->table($this->table());
    }

    protected function insertRecord(array $attributes): int
    {
        return $this->newQuery()->insertGetId($attributes + $this->timestamps(true));
    }
}
