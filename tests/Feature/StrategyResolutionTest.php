<?php

namespace Tests\Feature;

use App\Repositories\Contracts\ArticleRepositoryInterface;
use App\Repositories\Eloquent\ArticleRepository as Eloquent;
use App\Repositories\QueryBuilder\ArticleRepository as QueryBuilder;
use InvalidArgumentException;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use Vediana\RepositorySwitcher\RepositoryResolver;
use Vediana\RepositorySwitcher\RepositoryStrategy;

class StrategyResolutionTest extends TestCase
{
    public function test_a_normalized_runtime_override_does_not_change_default_binding(): void
    {
        // Arrange
        config(['repositories.strategy.default' => 'eloquent']);
        $resolver = app(RepositoryResolver::class);

        // Act
        $explicit = $resolver->resolve(ArticleRepositoryInterface::class, ' Query_Builder ');
        $default = app(ArticleRepositoryInterface::class);
        config(['repositories.strategy.default' => 'QueryBuilder']);
        $configured = app(ArticleRepositoryInterface::class);
        $eloquent = $resolver->resolve(ArticleRepositoryInterface::class, RepositoryStrategy::Eloquent);

        // Assert
        $this->assertInstanceOf(QueryBuilder::class, $explicit);
        $this->assertInstanceOf(Eloquent::class, $default);
        $this->assertInstanceOf(QueryBuilder::class, $configured);
        $this->assertInstanceOf(Eloquent::class, $eloquent);
        $this->assertSame('QueryBuilder', config('repositories.strategy.default'));
    }

    public function test_invalid_configured_strategy_is_rejected(): void
    {
        // Arrange
        config(['repositories.strategy.default' => 'unknown']);

        // Act / Assert
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('unknown');
        app(ArticleRepositoryInterface::class);
    }

    public function test_published_configuration_can_be_cached(): void
    {
        // Arrange
        $relativeCache = 'bootstrap/cache/repositories-test-'.bin2hex(random_bytes(6)).'.php';
        $cache = base_path($relativeCache);
        $environment = ['APP_CONFIG_CACHE' => $relativeCache, 'REPOSITORY_STRATEGY' => 'querybuilder'];

        try {
            // Act
            (new Process([PHP_BINARY, 'artisan', 'config:cache'], base_path(), $environment))->mustRun();
            $cached = require $cache;

            // Assert
            $this->assertSame('querybuilder', $cached['repositories']['strategy']['default']);
            $this->assertSame(QueryBuilder::class, $cached['repositories']['implementations'][ArticleRepositoryInterface::class]['querybuilder']);
        } finally {
            if (is_file($cache)) {
                unlink($cache);
            }
        }
    }

    public function test_another_contract_can_be_registered(): void
    {
        // Arrange
        $resolver = app(RepositoryResolver::class);

        // Act
        $resolver->register(OtherRepository::class, ['eloquent' => OtherImplementation::class]);
        $repository = app(OtherRepository::class);

        // Assert
        $this->assertInstanceOf(OtherImplementation::class, $repository);
        $this->assertInstanceOf(Eloquent::class, app(ArticleRepositoryInterface::class));
    }

    public function test_incompatible_registration_is_rejected(): void
    {
        // Arrange
        $resolver = app(RepositoryResolver::class);

        // Act / Assert
        $this->expectException(InvalidArgumentException::class);
        $resolver->register(OtherRepository::class, ['eloquent' => QueryBuilder::class]);
    }
}

interface OtherRepository {}

final class OtherImplementation implements OtherRepository {}
