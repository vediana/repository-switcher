<?php

namespace Vediana\RepositorySwitcher;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

final class RepositoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/repository-switcher.php', 'repositories');
        $this->app->singleton(RepositoryResolver::class);

        $registrations = $this->app->make(Config::class)->get('repositories.implementations');
        if (! is_array($registrations)) {
            throw new InvalidArgumentException('repositories.implementations must be an array.');
        }

        $resolver = $this->app->make(RepositoryResolver::class);
        foreach ($registrations as $contract => $implementations) {
            if (! is_string($contract) || ! interface_exists($contract) || ! is_array($implementations)) {
                throw new InvalidArgumentException('Expected a repository interface and a strategy map.');
            }

            foreach ($implementations as $strategy => $implementation) {
                if (! is_string($strategy) || ! is_string($implementation) || ! class_exists($implementation)) {
                    throw new InvalidArgumentException("Invalid strategy map for $contract.");
                }
            }

            $resolver->register($contract, $implementations);
        }
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/repository-switcher.php' => $this->app->configPath('repositories.php'),
        ], 'repository-switcher-config');
    }
}
