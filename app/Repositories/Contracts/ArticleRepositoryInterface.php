<?php

namespace App\Repositories\Contracts;

use Vediana\RepositorySwitcher\Record;
use Vediana\RepositorySwitcher\Repository;

/**
 * Interface ArticleReposInterface
 */
interface ArticleRepositoryInterface extends Repository
{
    public function findBySlug(string $slug): ?Record;
}
