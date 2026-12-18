<?php

namespace Vediana\RepositorySwitcher;

use Closure;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use RuntimeException;
use stdClass;

abstract class DatabaseRepository implements Repository
{
    /** @param EloquentBuilder<Model>|Builder $query */
    private function sql(EloquentBuilder|Builder $query): Builder
    {
        return $query instanceof EloquentBuilder ? $query->getQuery() : $query;
    }

    /** @return EloquentBuilder<Model>|Builder */
    abstract protected function newQuery(): EloquentBuilder|Builder;

    /** @return list<string> */
    abstract protected function writableFields(): array;

    /** @return list<string> */
    abstract protected function filterableFields(): array;

    /** @return list<string> */
    abstract protected function sortableFields(): array;

    /** @param array<string, scalar|null> $attributes */
    abstract protected function insertRecord(array $attributes): int;

    /** @return array<string, string> */
    protected function timestamps(bool $creating): array
    {
        return [];
    }

    /** @return EloquentBuilder<Model>|Builder */
    private function query(Criteria $criteria, bool $ordered = true): EloquentBuilder|Builder
    {
        $query = $this->newQuery();
        $sql = $this->sql($query);

        foreach ($criteria->filters as $filter) {
            if (! in_array($filter->field, $this->filterableFields(), true)) {
                throw new InvalidArgumentException("Filtering by '$filter->field' is unavailable.");
            }
            $filter->apply($sql);
        }

        $sorted = [];
        foreach ($criteria->sorts as $sort) {
            if (! in_array($sort->field, $this->sortableFields(), true) || isset($sorted[$sort->field])) {
                throw new InvalidArgumentException("Invalid or duplicate sort field '$sort->field'.");
            }
            $sorted[$sort->field] = true;
            if ($ordered) {
                $sql->orderBy($sort->field, $sort->direction);
            }
        }

        if ($ordered && ! isset($sorted['id'])) {
            $sql->orderBy('id');
        }

        return $query;
    }

    private function record(Model|stdClass $row): Record
    {
        $attributes = $row instanceof Model ? $row->getAttributes() : get_object_vars($row);
        $id = $attributes['id'] ?? null;
        if (is_string($id) && ctype_digit($id)) {
            $id = filter_var($id, FILTER_VALIDATE_INT);
        }
        if (! is_int($id)) {
            throw new RuntimeException('Repositories require an integer id column.');
        }
        unset($attributes['id']);

        return new Record($id, $attributes);
    }

    public function all(Criteria $criteria = new Criteria): Collection
    {
        return $this->query($criteria)->get()->map($this->record(...))->values();
    }

    public function find(int $id): ?Record
    {
        $row = $this->newQuery()->where('id', $id)->first();

        return $row === null ? null : $this->record($row);
    }

    public function findOrFail(int $id): Record
    {
        return $this->find($id) ?? throw $this->missing($id);
    }

    public function findMany(array $ids): Collection
    {
        $this->validateIds($ids);

        return $this->newQuery()->whereIn('id', $ids)->orderBy('id')->get()->map($this->record(...))->values();
    }

    public function first(Criteria $criteria = new Criteria): ?Record
    {
        $row = $this->query($criteria)->first();

        return $row === null ? null : $this->record($row);
    }

    public function firstOrFail(Criteria $criteria = new Criteria): Record
    {
        return $this->first($criteria) ?? throw $this->missing();
    }

    public function exists(Criteria $criteria = new Criteria): bool
    {
        return $this->query($criteria, ordered: false)->exists();
    }

    public function count(Criteria $criteria = new Criteria): int
    {
        return $this->query($criteria, ordered: false)->count();
    }

    public function create(array $attributes): Record
    {
        $this->validateAttributes($attributes);

        return $this->transaction(fn () => $this->findOrFail($this->insertRecord($attributes)));
    }

    public function update(int $id, array $attributes): Record
    {
        $this->validateAttributes($attributes);

        return $this->transaction(function () use ($id, $attributes): Record {
            // Read after the write while its transaction still holds the row lock.
            if ($attributes !== []) {
                $this->updateMany([$id], $attributes);
            }

            return $this->findOrFail($id);
        });
    }

    public function createOrUpdate(array $attributes, ?int $id = null): Record
    {
        return $id === null ? $this->create($attributes) : $this->update($id, $attributes);
    }

    public function delete(int $id): bool
    {
        return $this->deleteMany([$id]) === 1;
    }

    public function deleteMany(array $ids): int
    {
        $this->validateIds($ids);

        return $ids === [] ? 0 : $this->sql($this->newQuery())->whereIn('id', $ids)->delete();
    }

    public function updateMany(array $ids, array $attributes): int
    {
        $this->validateIds($ids);
        $this->validateAttributes($attributes);

        if ($ids === [] || $attributes === []) {
            return 0;
        }

        return $this->sql($this->newQuery())->whereIn('id', $ids)->update($attributes + $this->timestamps(false));
    }

    public function insertMany(array $rows): void
    {
        $groups = [];
        $columns = [];
        $timestamps = $this->timestamps(true);
        foreach ($rows as $row) {
            $this->validateAttributes($row);
            if ($row === []) {
                throw new InvalidArgumentException('Bulk insert rows must contain at least one writable field.');
            }
            $row += $timestamps;
            ksort($row);
            if ($columns !== array_keys($row)) {
                $columns = array_keys($row);
                $groups[] = [];
            }
            $groups[array_key_last($groups)][] = $row;
        }

        if ($groups === []) {
            return;
        }

        $this->transaction(function () use ($groups): void {
            foreach ($groups as $rows) {
                if (! $this->sql($this->newQuery())->insert($rows)) {
                    throw new RuntimeException('Bulk insert failed.');
                }
            }
        });
    }

    public function paginate(Criteria $criteria = new Criteria, int $perPage = 15, ?int $page = null): LengthAwarePaginator
    {
        $this->validatePage($perPage, $page);

        return $this->query($criteria)->paginate($perPage, page: $page)->through($this->record(...));
    }

    public function simplePaginate(Criteria $criteria = new Criteria, int $perPage = 15, ?int $page = null): Paginator
    {
        $this->validatePage($perPage, $page);

        $paginator = $this->query($criteria)->simplePaginate($perPage, page: $page);
        if (! $paginator instanceof Paginator) {
            throw new RuntimeException('The database strategy must use Laravel’s concrete simple paginator.');
        }

        return $paginator->through($this->record(...));
    }

    public function cursorPaginate(int $perPage = 15, ?Cursor $cursor = null, Criteria $criteria = new Criteria): CursorPaginator
    {
        $this->validatePage($perPage);
        if ($criteria->sorts !== []) {
            throw new InvalidArgumentException('Cursor pagination orders by id; custom sorting is unavailable.');
        }

        $paginator = $this->query($criteria)->cursorPaginate($perPage, cursor: $cursor);
        if (! $paginator instanceof CursorPaginator) {
            throw new RuntimeException('The database strategy must use Laravel’s concrete cursor paginator.');
        }

        return $paginator->through($this->record(...));
    }

    public function transaction(Closure $operation): mixed
    {
        $connection = $this->sql($this->newQuery())->getConnection();

        return $connection->transaction($operation);
    }

    /** @return ModelNotFoundException<Model> */
    private function missing(?int $id = null): ModelNotFoundException
    {
        $message = $id === null ? 'No matching record.' : "No record exists with id $id.";

        return new ModelNotFoundException($message);
    }

    /** @param array<array-key, mixed> $attributes */
    private function validateAttributes(array $attributes): void
    {
        $allowed = $this->writableFields();
        foreach ($attributes as $field => $value) {
            if ($field === 'id' || ! in_array($field, $allowed, true) || ($value !== null && ! is_scalar($value))) {
                throw new InvalidArgumentException("Invalid or protected write field '$field'.");
            }
        }
    }

    /** @param array<array-key, mixed> $ids */
    private function validateIds(array $ids): void
    {
        foreach ($ids as $id) {
            if (! is_int($id)) {
                throw new InvalidArgumentException('Record identifiers must be integers.');
            }
        }
    }

    private function validatePage(int $perPage, ?int $page = null): void
    {
        if ($perPage < 1 || ($page !== null && $page < 1)) {
            throw new InvalidArgumentException('Page size and number must be positive.');
        }
    }
}
