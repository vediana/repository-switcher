<?php

use App\Repositories\Contracts\ArticleRepositoryInterface;
use App\Repositories\Eloquent\ArticleRepository;

return [
    'strategy' => [
        'default' => env('REPOSITORY_STRATEGY', 'eloquent'),
    ],
    'implementations' => [
        ArticleRepositoryInterface::class => [
            'eloquent' => ArticleRepository::class,
            'querybuilder' => App\Repositories\QueryBuilder\ArticleRepository::class,
        ],
    ],
];
