<?php

namespace Vediana\RepositorySwitcher;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use RuntimeException;

abstract class EloquentRepository extends DatabaseRepository
{
    protected function __construct(protected readonly Model $model)
    {
        if ($model->getKeyName() !== 'id' || $model->getKeyType() !== 'int' || ! $model->getIncrementing()
            || $model->getGlobalScopes() !== []) {
            throw new InvalidArgumentException('Eloquent repositories require a model with an auto-incrementing integer id and no global scopes.');
        }
    }

    /** @return Builder<Model> */
    protected function newQuery(): Builder
    {
        return $this->model->newQueryWithoutRelationships();
    }

    protected function insertRecord(array $attributes): int
    {
        $model = $this->model->newInstance();
        if (! $model->forceFill($attributes)->save() || ! is_int($model->getKey())) {
            throw new RuntimeException('Eloquent insert did not return an integer identifier.');
        }

        return $model->getKey();
    }

    protected function timestamps(bool $creating): array
    {
        if (! $this->model->usesTimestamps()) {
            return [];
        }

        $timestamp = $this->model->freshTimestampString();
        $timestamps = [];
        if ($this->model->getUpdatedAtColumn() !== null) {
            $timestamps[$this->model->getUpdatedAtColumn()] = $timestamp;
        }
        if ($creating && $this->model->getCreatedAtColumn() !== null) {
            $timestamps[$this->model->getCreatedAtColumn()] = $timestamp;
        }

        return $timestamps;
    }
}
