<?php

namespace App\Repositories;

use Vediana\RepositorySwitcher\Criteria;
use Vediana\RepositorySwitcher\Filter;
use Vediana\RepositorySwitcher\Record;

trait ArticleFields
{
    public function findBySlug(string $slug): ?Record
    {
        return $this->first(new Criteria([new Filter('slug', '=', $slug)]));
    }

    protected function writableFields(): array
    {
        return ['heading', 'slug', 'content', 'title', 'description', 'status'];
    }

    protected function filterableFields(): array
    {
        return ['id', 'slug', 'heading', 'status', 'title', 'created_at'];
    }

    protected function sortableFields(): array
    {
        return ['id', 'slug', 'heading', 'status', 'created_at'];
    }
}
