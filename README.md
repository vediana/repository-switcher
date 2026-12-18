# Repository Switcher

Repository Switcher lets a Laravel application inject the same repository interface with either Eloquent or Query Builder behind it. The library lives in `src/`. The `app/` directory contains a runnable Article example.

## Requirements and installation

The package targets Laravel 13 and PHP 8.3–8.5. The checkout locks Laravel 13.48.0 and resolves dependencies against PHP 8.3, the minimum required by Laravel 13. The development suite needs PDO SQLite.

In an existing Laravel application, install `vediana/repository-switcher` with Composer. If consuming the feature branch before a tagged release, add the organization repository as a VCS source and select the branch explicitly.

~~~sh
composer config repositories.repository-switcher vcs https://github.com/vediana/repository-switcher
composer require vediana/repository-switcher:dev-feat/laravel-upgrade-and-repository-refactor
php artisan vendor:publish --tag=repository-switcher-config
~~~

Laravel discovers the package provider through Composer. The published file is `config/repositories.php`. Add `REPOSITORY_STRATEGY=eloquent` or `REPOSITORY_STRATEGY=querybuilder` to the application's `.env`. Eloquent is the default. Run `php artisan config:cache` after changing the deployed environment or repository mappings.

## Registering and resolving repositories

Create an application interface that extends `Vediana\RepositorySwitcher\Repository`. Add methods for your domain, such as the example's `findBySlug(string $slug): ?Record`. Implement the interface with the `EloquentRepository` and `QueryBuilderRepository` base classes:

- The Eloquent implementation passes an injected model to its parent constructor. The model supplies the table and connection.
- The Query Builder implementation passes the desired Laravel database connection to its parent constructor and implements `table()`. The example obtains both from the same Article model. Override `timestamps(bool $creating): array` to supply timestamps for its schema.
- Each implementation provides `writableFields()`, `filterableFields()` and `sortableFields()`. Share them between the two adapters when they target the same schema.

See the [Article contract](app/Repositories/Contracts/ArticleRepositoryInterface.php), [Eloquent implementation](app/Repositories/Eloquent/ArticleRepository.php), and [Query Builder implementation](app/Repositories/QueryBuilder/ArticleRepository.php).

Add a mapping for each application interface in `config/repositories.php`:

~~~php
use App\Repositories\Contracts\ArticleRepositoryInterface;
use App\Repositories\Eloquent\ArticleRepository as EloquentArticles;
use App\Repositories\QueryBuilder\ArticleRepository as QueryBuilderArticles;

return [
    'strategy' => ['default' => env('REPOSITORY_STRATEGY', 'eloquent')],
    'implementations' => [
        ArticleRepositoryInterface::class => [
            'eloquent' => EloquentArticles::class,
            'querybuilder' => QueryBuilderArticles::class,
        ],
    ],
];
~~~

Type-hint the contract in a consumer's constructor for default resolution. Inject `RepositoryResolver` for a runtime override scoped to a single call:

~~~php
use App\Repositories\Contracts\ArticleRepositoryInterface;
use Vediana\RepositorySwitcher\RepositoryResolver;
use Vediana\RepositorySwitcher\RepositoryStrategy;

function findExample(RepositoryResolver $resolver): ?\Vediana\RepositorySwitcher\Record
{
    $articles = $resolver->resolve(ArticleRepositoryInterface::class, RepositoryStrategy::QueryBuilder);

    return $articles->findBySlug('example');
}
~~~

Case, surrounding whitespace, and the `query-builder` and `query_builder` spellings are normalized. Missing mappings, unknown strategies and incompatible registrations throw `InvalidArgumentException`. A call-time override leaves the container's default selection intact. Additional strategy names can be mapped to classes that implement the same contract. Providers can also register a complete mapping through `RepositoryResolver::register()` during bootstrap.

## Common contract

`Record` is a read-only DTO with an integer `id` and raw database `attributes`. JSON serialization flattens those fields. Raw values use the underlying PDO driver's types, and model accessors, hidden fields and relationships are outside this serialization boundary. Select fields explicitly when exposing a record through your application's HTTP API.

| API | Behavior |
| --- | --- |
| `all`, `findMany` | Return a collection of records, empty when there are no matches. `findMany` orders by ID and omits missing and repeated IDs. |
| `find`, `first` | Return one record or `null`. |
| `findOrFail`, `firstOrFail` | Throw Laravel's `ModelNotFoundException` on a miss. |
| `exists`, `count` | Accept optional filters and return a boolean or integer. |
| `create`, `update` | Return the persisted record. Update throws when the ID is absent. An empty update reads the current record. |
| `createOrUpdate` | Creates when the ID is omitted and updates that exact record when supplied. |
| `delete`, `deleteMany` | Hard-delete by ID and return success or the deleted-row count, respectively. |
| `insertMany` | Inserts rows atomically. Consecutive rows with the same columns share an insert. Schema defaults apply to omitted attributes. |
| `updateMany` | Updates explicit IDs and returns the driver's affected-row count. Empty IDs or attributes produce zero. |

Database constraints govern duplicate keys and required values. The one-table bases require an auto-incrementing integer `id` and use the write field allowlist independently of Eloquent fillable settings. Single Eloquent creates use model persistence, including any model events or mutators the application defines. Use plain models with strategy-independent behavior for interchangeable registrations. Bulk writes, updates and deletes in the common bases use SQL directly and bypass model events and mutators.

## Filtering, sorting and pagination

~~~php
use Vediana\RepositorySwitcher\Criteria;
use Vediana\RepositorySwitcher\Filter;
use Vediana\RepositorySwitcher\Sort;

$criteria = new Criteria(
    filters: [new Filter('status', 'in', [1, 2]), new Filter('title', 'not null')],
    sorts: [new Sort('created_at', 'desc')],
);

$first = $articles->first($criteria);
$page = $articles->paginate($criteria, perPage: 20, page: 1);
$simple = $articles->simplePaginate($criteria, perPage: 20, page: 1);
$cursorPage = $articles->cursorPaginate(perPage: 20, criteria: new Criteria($criteria->filters));
~~~

Filters combine with AND. Supported operators are `=`, `!=`, `<`, `<=`, `>`, `>=`, `like`, `in`, `not in`, `between`, `null` and `not null`. The repository accepts only allowlisted columns and passes data values through Laravel's query bindings. Sort accepts `asc` or `desc`. The ID supplies the default order and breaks ties after custom sorting. The native Laravel paginators preserve their respective metadata and return the same DTO. Cursor pagination uses the unique ID as its only order and accepts a Laravel `Cursor`, for example `$cursorPage->nextCursor()`.

## Transactions and advanced queries

~~~php
$record = $articles->transaction(function () use ($articles) {
    $article = $articles->create(['slug' => 'example', 'heading' => 'Draft']);

    return $articles->update($article->id, ['heading' => 'Ready']);
});
~~~

The callback runs on the repository's Laravel connection, with Laravel rollback and nested savepoint behavior. Operations on a separate connection do not participate in that transaction.

For domain-specific queries, add an explicit method to your application interface. The base adapters expose protected `newQuery()` methods that create fresh builders. Implement joins, projections, distinct, grouping, aggregate filters or nested predicates in such methods, with deliberate equivalence tests before sharing them across strategies. Use native Laravel builders where these features are primary to the use case.

Use an Eloquent-specific contract for eager loading, relationship filters or counts, nested relationships, model scopes and soft deletes. The shared bases do not guess relationship joins and reject models with global scopes, including Laravel's soft-delete scope. Atomic upserts, first-or-create, update-or-create by natural key, increments and decrements belong in domain-specific operations with the correct constraints, locking and database semantics. Laravel 13 MySQL/MariaDB upserts have their own conflict-target rules.

## Moving from the Laravel 9 example

Replace the mutable `StrategyContext` and calls such as `->eloquent()->list()` with contract injection, `all($criteria)` and, where needed, an explicit resolver call. Replace repository `store()` with `create()`, and `destroy()` with `delete($id)`. Updates now accept integer IDs. Migrate model, object and collection return assumptions to `Record`, and use `findOrFail()` when absence should raise an exception. Move HTTP resources and relationship-specific behavior into the consuming application.

The demo has JSON endpoints under `/admin/articles`. Reads use the slug, and update/delete use numeric IDs. Writes use Sanctum authentication and the web middleware group. The demo retains the existing Laravel application bootstrap and migration layout.

## Development and quality checks

~~~sh
composer install
composer validate --strict
composer check-platform-reqs
composer test
composer analyse
composer format:check
~~~

PHPUnit runs HTTP, resolver, config-cache and shared contract tests for Eloquent and Query Builder on isolated SQLite. Larastan runs PHPStan at level 8 on the package and repository-facing application code. Pint covers the package, demo integration, tests and benchmark. Run `composer format` to apply formatting. The GitHub Actions workflow runs the checks across PHP 8.3, 8.4 and 8.5 on feature pushes and PRs to `main`.

For changes to shared behavior, add an Arrange–Act–Assert regression case to the two-strategy suite. Run it before modifying the implementation. Keep application-specific coverage alongside the affected example. Submit a PR against `main` describing behavior and migration impact.

## Optional benchmark

~~~sh
php scripts/benchmark.php eloquent
php scripts/benchmark.php querybuilder
~~~

Each process creates a dedicated SQLite in-memory database with 2,000 seed rows. The script warms up lookups and pagination, then reports elapsed milliseconds, incremental PHP peak bytes, SQL statements reported by Laravel, and Eloquent `retrieved` events. It covers lookup, multirecord retrieval, filtering, full pagination, and 100-row bulk writes. Joins are outside the common API and are excluded. Compare several runs on the same host. The benchmark includes PHP hydration and listeners, excludes network and database server costs, and does not predict production throughput.
