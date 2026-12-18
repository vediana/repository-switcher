<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ArticleHttpTest extends TestCase
{
    use RefreshDatabase;

    public static function strategies(): array
    {
        return [['eloquent'], ['querybuilder']];
    }

    #[DataProvider('strategies')]
    public function test_article_routes_use_the_configured_repository(string $strategy): void
    {
        // Arrange
        config(['repositories.strategy.default' => $strategy]);
        $this->actingAs(User::factory()->create());

        // Act
        $created = $this->postJson('/admin/articles', ['slug' => 'example', 'heading' => 'Original']);
        $id = $created->json('id');
        $updated = $this->patchJson("/admin/articles/$id", ['slug' => 'example', 'heading' => 'Updated']);
        $show = $this->getJson('/admin/articles/example');
        $index = $this->getJson('/admin/articles');
        $delete = $this->deleteJson("/admin/articles/$id");
        $missing = $this->getJson('/admin/articles/example');

        // Assert
        $created->assertCreated()->assertJsonPath('status', 0);
        $updated->assertOk()->assertJsonPath('heading', 'Updated');
        $show->assertOk()->assertJsonPath('heading', 'Updated');
        $index->assertOk()->assertJsonCount(1);
        $delete->assertNoContent();
        $missing->assertNotFound();
    }

    public function test_out_of_range_article_id_returns_not_found(): void
    {
        // Arrange
        $this->actingAs(User::factory()->create());

        // Act
        $response = $this->deleteJson('/admin/articles/9999999999999999999999999999999');

        // Assert
        $response->assertNotFound();
    }

    public function test_artisan_lists_the_demo_routes(): void
    {
        // Arrange
        $arguments = ['--except-vendor' => true, '--json' => true];

        // Act
        $command = $this->artisan('route:list', $arguments);

        // Assert
        $command->expectsOutputToContain('admin.articles.index')->assertSuccessful();
    }
}
