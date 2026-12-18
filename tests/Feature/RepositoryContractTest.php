<?php

namespace Tests\Feature;

use App\Repositories\Contracts\ArticleRepositoryInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;
use Vediana\RepositorySwitcher\Criteria;
use Vediana\RepositorySwitcher\Filter;
use Vediana\RepositorySwitcher\RepositoryResolver;
use Vediana\RepositorySwitcher\Sort;

class RepositoryContractTest extends TestCase
{
    use RefreshDatabase;

    public static function strategies(): array
    {
        return [['eloquent'], ['querybuilder']];
    }

    private function repository(string $strategy): ArticleRepositoryInterface
    {
        return app(RepositoryResolver::class)->resolve(ArticleRepositoryInterface::class, $strategy);
    }

    #[DataProvider('strategies')]
    public function test_create_read_update_and_delete(string $strategy): void
    {
        // Arrange
        $repository = $this->repository($strategy);
        $this->assertNull($repository->find(123));
        $this->assertNull($repository->first());
        $this->assertNull($repository->findBySlug('missing'));

        // Act
        $created = $repository->createOrUpdate(['slug' => 'first', 'heading' => 'Original']);
        $updated = $repository->createOrUpdate(['heading' => 'Updated'], $created->id);
        $found = $repository->findOrFail($created->id);
        $bySlug = $repository->findBySlug('first');
        $many = $repository->findMany([$created->id, 123]);
        $exists = $repository->exists();
        $deleted = $repository->delete($created->id);

        // Assert
        $this->assertSame(0, $created->attributes['status']);
        $this->assertSame('Updated', $updated->attributes['heading']);
        $this->assertEquals($updated, $found);
        $this->assertEquals($updated, $bySlug);
        $this->assertEquals([$updated], $many->all());
        $this->assertTrue($exists);
        $this->assertTrue($deleted);
        $this->assertFalse($repository->delete($created->id));
        $this->assertSame(0, $repository->count());
    }

    #[DataProvider('strategies')]
    public function test_missing_record_throws_only_on_required_lookup(string $strategy): void
    {
        // Arrange
        $repository = $this->repository($strategy);

        // Act / Assert
        $this->expectException(ModelNotFoundException::class);
        $repository->findOrFail(99);
    }

    #[DataProvider('strategies')]
    public function test_filter_sort_and_paginate(string $strategy): void
    {
        // Arrange
        $repository = $this->repository($strategy);
        $repository->insertMany([
            ['slug' => 'a', 'heading' => 'Same', 'status' => 1],
            ['slug' => 'b', 'heading' => 'Same', 'status' => 1],
            ['slug' => 'c', 'heading' => 'Other', 'status' => 0],
        ]);
        $criteria = new Criteria([new Filter('status', '=', 1), new Filter('title', 'null')], [new Sort('heading')]);

        // Act
        $page = $repository->paginate($criteria, 1, 2);
        $simple = $repository->simplePaginate($criteria, 1, 1);
        $cursor = $repository->cursorPaginate(1);
        $next = $repository->cursorPaginate(1, $cursor->nextCursor());
        $first = $repository->firstOrFail($criteria);

        // Assert
        $this->assertSame(2, $page->total());
        $this->assertSame('b', $page->items()[0]->attributes['slug']);
        $this->assertTrue($simple->hasMorePages());
        $this->assertSame('b', $next->items()[0]->attributes['slug']);
        $this->assertSame('a', $first->attributes['slug']);
    }

    #[DataProvider('strategies')]
    public function test_rejects_non_whitelisted_columns(string $strategy): void
    {
        // Arrange
        $repository = $this->repository($strategy);
        $criteria = new Criteria([new Filter('unlisted_column', '=', 1)]);

        // Act / Assert
        $this->expectException(InvalidArgumentException::class);
        $repository->all($criteria);
    }

    #[DataProvider('strategies')]
    public function test_bulk_writes_and_nested_transaction_rollback(string $strategy): void
    {
        // Arrange
        $repository = $this->repository($strategy);
        $repository->insertMany([['slug' => 'keep', 'heading' => 'Keep']]);
        $id = $repository->firstOrFail()->id;

        // Act
        $repository->transaction(function () use ($repository, $id): void {
            $repository->updateMany([$id], ['heading' => 'Committed']);

            try {
                $repository->transaction(function () use ($repository, $id): void {
                    $repository->deleteMany([$id]);
                    throw new RuntimeException('rollback');
                });
            } catch (RuntimeException $exception) {
                $this->assertSame('rollback', $exception->getMessage());
            }
        });

        // Assert
        $this->assertSame('Committed', $repository->findOrFail($id)->attributes['heading']);
        $this->assertSame(1, $repository->deleteMany([$id]));
        $this->assertSame([], $repository->all()->all());
    }

    #[DataProvider('strategies')]
    public function test_bulk_insert_preserves_order_for_different_column_sets(string $strategy): void
    {
        // Arrange
        $repository = $this->repository($strategy);
        $rows = [
            ['slug' => 'first', 'heading' => 'First'],
            ['slug' => 'second', 'heading' => 'Second', 'status' => 1],
            ['slug' => 'third', 'heading' => 'Third'],
        ];

        // Act
        $repository->insertMany($rows);
        $records = $repository->all();

        // Assert
        $this->assertSame(['first', 'second', 'third'], $records->map(fn ($record) => $record->attributes['slug'])->all());
    }

    #[DataProvider('strategies')]
    public function test_bulk_insert_rolls_back_earlier_batches_when_a_later_batch_fails(string $strategy): void
    {
        // Arrange
        $repository = $this->repository($strategy);
        $repository->create(['slug' => 'taken', 'heading' => 'Existing']);
        $error = null;

        // Act
        try {
            $repository->insertMany([
                ['slug' => 'new', 'heading' => 'New'],
                ['slug' => 'taken', 'heading' => 'Duplicate', 'status' => 1],
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            $error = $exception;
        }

        // Assert
        $this->assertInstanceOf(UniqueConstraintViolationException::class, $error);
        $this->assertSame(1, $repository->count());
    }

    #[DataProvider('strategies')]
    public function test_create_or_update_with_an_unknown_id_does_not_insert(string $strategy): void
    {
        // Arrange
        $repository = $this->repository($strategy);
        $error = null;

        // Act
        try {
            $repository->createOrUpdate(['slug' => 'missing', 'heading' => 'Missing'], 99);
        } catch (ModelNotFoundException $exception) {
            $error = $exception;
        }

        // Assert
        $this->assertInstanceOf(ModelNotFoundException::class, $error);
        $this->assertSame(0, $repository->count());
    }
}
