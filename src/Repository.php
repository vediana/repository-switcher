<?php

namespace Vediana\RepositorySwitcher;

use Closure;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;

interface Repository
{
    /** @return Collection<int, Record> */
    public function all(Criteria $criteria = new Criteria): Collection;

    public function find(int $id): ?Record;

    public function findOrFail(int $id): Record;

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Record>
     */
    public function findMany(array $ids): Collection;

    public function first(Criteria $criteria = new Criteria): ?Record;

    public function firstOrFail(Criteria $criteria = new Criteria): Record;

    public function exists(Criteria $criteria = new Criteria): bool;

    public function count(Criteria $criteria = new Criteria): int;

    /** @param array<string, scalar|null> $attributes */
    public function create(array $attributes): Record;

    /** @param array<string, scalar|null> $attributes */
    public function update(int $id, array $attributes): Record;

    /** @param array<string, scalar|null> $attributes */
    public function createOrUpdate(array $attributes, ?int $id = null): Record;

    public function delete(int $id): bool;

    /** @param list<int> $ids */
    public function deleteMany(array $ids): int;

    /** @param list<array<string, scalar|null>> $rows */
    public function insertMany(array $rows): void;

    /**
     * @param  list<int>  $ids
     * @param  array<string, scalar|null>  $attributes
     */
    public function updateMany(array $ids, array $attributes): int;

    /** @return LengthAwarePaginator<int, Record> */
    public function paginate(Criteria $criteria = new Criteria, int $perPage = 15, ?int $page = null): LengthAwarePaginator;

    /** @return Paginator<int, Record> */
    public function simplePaginate(Criteria $criteria = new Criteria, int $perPage = 15, ?int $page = null): Paginator;

    /** @return CursorPaginator<int, Record> */
    public function cursorPaginate(int $perPage = 15, ?Cursor $cursor = null, Criteria $criteria = new Criteria): CursorPaginator;

    /**
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    public function transaction(Closure $operation): mixed;
}
