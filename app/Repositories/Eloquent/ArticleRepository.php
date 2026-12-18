<?php

namespace App\Repositories\Eloquent;

use App\Models\Article;
use App\Repositories\ArticleFields;
use App\Repositories\Contracts\ArticleRepositoryInterface;
use Vediana\RepositorySwitcher\EloquentRepository;

final class ArticleRepository extends EloquentRepository implements ArticleRepositoryInterface
{
    use ArticleFields;

    public function __construct(Article $model)
    {
        parent::__construct($model);
    }
}
