<?php

namespace Vediana\RepositorySwitcher;

use Illuminate\Database\Query\Builder;
use InvalidArgumentException;

final readonly class Filter
{
    /** @param scalar|array<array-key, mixed>|null $value */
    public function __construct(public string $field, public string $operator, public string|int|float|bool|array|null $value = null)
    {
        $valid = match ($operator) {
            '=', '!=', '<', '<=', '>', '>=', 'like' => is_scalar($value),
            'in', 'not in' => is_array($value) && array_is_list($value) && count(array_filter($value, is_scalar(...))) === count($value),
            'between' => is_array($value) && array_is_list($value) && count($value) === 2 && count(array_filter($value, is_scalar(...))) === count($value),
            'null', 'not null' => $value === null,
            default => false,
        };

        if (! $valid) {
            throw new InvalidArgumentException("Invalid filter operator or value for '$field' ($operator).");
        }
    }

    /** @internal Repositories must whitelist the field before applying a filter. */
    public function apply(Builder $query): void
    {
        match ($this->operator) {
            'in' => $query->whereIn($this->field, (array) $this->value),
            'not in' => $query->whereNotIn($this->field, (array) $this->value),
            'between' => $query->whereBetween($this->field, (array) $this->value),
            'null' => $query->whereNull($this->field),
            'not null' => $query->whereNotNull($this->field),
            default => $query->where($this->field, $this->operator, $this->value),
        };
    }
}
