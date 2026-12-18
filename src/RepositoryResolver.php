<?php

namespace Vediana\RepositorySwitcher;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;
use LogicException;
use ReflectionClass;

final class RepositoryResolver
{
    /** @var array<class-string, array<string, class-string>> */
    private array $implementations = [];

    public function __construct(private readonly Container $container, private readonly Config $config) {}

    /**
     * Register a complete strategy map for a contract during application bootstrap.
     *
     * @param  class-string  $contract
     * @param  array<string, class-string>  $implementations
     */
    public function register(string $contract, array $implementations): void
    {
        if (! interface_exists($contract) || $implementations === [] || isset($this->implementations[$contract])) {
            throw new InvalidArgumentException("Invalid or duplicate repository registration for $contract.");
        }

        $normalized = [];
        foreach ($implementations as $strategy => $implementation) {
            $key = RepositoryStrategy::normalize($strategy);
            if (isset($normalized[$key]) || ! is_subclass_of($implementation, $contract)
                || ! (new ReflectionClass($implementation))->isInstantiable()) {
                throw new InvalidArgumentException("Invalid or duplicate implementation for $contract ($key).");
            }
            $normalized[$key] = $implementation;
        }

        $this->implementations[$contract] = $normalized;
        $this->container->bind($contract, fn () => $this->resolve($contract));
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $contract
     * @return T
     */
    public function resolve(string $contract, RepositoryStrategy|string|null $strategy = null): object
    {
        $strategy ??= $this->config->get('repositories.strategy.default');
        if (! is_string($strategy) && ! $strategy instanceof RepositoryStrategy) {
            throw new InvalidArgumentException('repositories.strategy.default must be a strategy name.');
        }

        $key = RepositoryStrategy::normalize($strategy instanceof RepositoryStrategy ? $strategy->value : $strategy);
        $implementation = $this->implementations[$contract][$key]
            ?? throw new InvalidArgumentException("No repository implementation for $contract using '$key'.");
        $repository = $this->container->make($implementation);

        if (! $repository instanceof $contract) {
            throw new LogicException("The container returned an incompatible repository for $contract.");
        }

        return $repository;
    }
}
