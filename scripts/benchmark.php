<?php

use App\Models\Article;
use App\Repositories\Contracts\ArticleRepositoryInterface;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Vediana\RepositorySwitcher\Criteria;
use Vediana\RepositorySwitcher\Filter;
use Vediana\RepositorySwitcher\RepositoryResolver;

require __DIR__.'/../vendor/autoload.php';

$strategy = $argv[1] ?? '';
if (! in_array($strategy, ['eloquent', 'querybuilder'], true)) {
    fwrite(STDERR, "Usage: php scripts/benchmark.php eloquent|querybuilder\n");
    exit(1);
}

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$app['config']->set('database.connections.repository_benchmark', [
    'driver' => 'sqlite',
    'database' => ':memory:',
    'prefix' => '',
]);
$app['config']->set('database.default', 'repository_benchmark');
$database = $app['db']->connection('repository_benchmark');
$database->getSchemaBuilder()->create('articles', function (Blueprint $table): void {
    $table->id();
    $table->string('slug')->unique();
    $table->string('heading');
    $table->integer('status')->default(0)->index();
    $table->timestamps();
});

$repository = $app->make(RepositoryResolver::class)->resolve(ArticleRepositoryInterface::class, $strategy);
foreach (array_chunk(range(1, 2000), 100) as $batch) {
    $repository->insertMany(array_map(fn (int $id) => [
        'slug' => "seed-$id",
        'heading' => 'Benchmark article',
        'status' => $id % 10,
    ], $batch));
}

$queries = 0;
$models = 0;
$database->listen(function (QueryExecuted $event) use (&$queries): void {
    if ($event->connectionName === 'repository_benchmark') {
        $queries++;
    }
});
Article::retrieved(function () use (&$models): void {
    $models++;
});

$measure = static function (string $name, int $iterations, Closure $operation) use (&$queries, &$models): void {
    $queries = $models = 0;
    memory_reset_peak_usage();
    $memory = memory_get_usage();
    $start = hrtime(true);
    for ($i = 1; $i <= $iterations; $i++) {
        $operation($i);
    }

    printf("%-16s %4d %9.2f %10d %8d %8d\n", $name, $iterations,
        (hrtime(true) - $start) / 1e6, memory_get_peak_usage() - $memory, $queries, $models);
};

$ids = range(500, 599);
$filter = new Criteria([new Filter('status', '=', 1)]);
$repository->find(500);
$repository->paginate($filter, 25, 2);

printf("%s | PHP %s | SQLite in memory | 2,000 seed rows\n", $strategy, PHP_VERSION);
printf("%-16s %4s %9s %10s %8s %8s\n", 'operation', 'runs', 'total ms', 'peak delta', 'SQL', 'models');
$measure('find', 200, fn () => $repository->find(500));
$measure('findMany 100', 100, fn () => $repository->findMany($ids));
$measure('filter 200', 100, fn () => $repository->all($filter));
$measure('paginate 25', 100, fn () => $repository->paginate($filter, 25, 2));
$measure('insertMany 100', 20, function (int $batch) use ($repository, $ids): void {
    $repository->insertMany(array_map(fn (int $id) => [
        'slug' => "batch-$batch-$id",
        'heading' => 'Bulk insert',
    ], $ids));
});
$measure('updateMany 100', 20, fn (int $batch) => $repository->updateMany($ids, ['heading' => "Bulk update $batch"]));
