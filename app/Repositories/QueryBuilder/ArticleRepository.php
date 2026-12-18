<?php

namespace App\Repositories\QueryBuilder;

use App\Models\Article;
use App\Repositories\ArticleFields;
use App\Repositories\Contracts\ArticleRepositoryInterface;
use Vediana\RepositorySwitcher\QueryBuilderRepository;

final class ArticleRepository extends QueryBuilderRepository implements ArticleRepositoryInterface
{
    use ArticleFields;

    public function __construct(private readonly Article $model)
    {
        parent::__construct($model->getConnection());
    }

    protected function table(): string
    {
        return $this->model->getTable();
    }

    protected function timestamps(bool $creating): array
    {
        $timestamp = $this->model->freshTimestampString();

        return $creating
            ? ['created_at' => $timestamp, 'updated_at' => $timestamp]
            : ['updated_at' => $timestamp];
    }
}
