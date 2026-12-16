<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Articles\ArticleSupplier;
use App\Domains\Settings\Modules;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The dashboard task and the stock filter "below minimum without preferred supplier" (TAK-0100).
 */
final class NoSupplierTaskTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers;

    public function test_only_articles_below_minimum_without_preferred_supplier_make_the_task(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        app(Modules::class)->update(['voorraad' => true]);
        $bare = $this->article('A.1');
        $covered = $this->article('B.1');
        $fine = $this->article('C.1');
        foreach ([$bare, $covered, $fine] as $article) {
            $this->receive($article, '1');
        }
        $this->putJson("/api/stock/articles/{$bare->id}/settings", ['min_qty' => '5'])->assertOk();
        $this->putJson("/api/stock/articles/{$covered->id}/settings", ['min_qty' => '5'])->assertOk();
        $this->putJson("/api/stock/articles/{$fine->id}/settings", ['min_qty' => '1'])->assertOk();
        $supplier = new Supplier;
        $supplier->forceFill(['name' => 'Bosta'])->save();
        $link = new ArticleSupplier;
        $link->forceFill(['article_id' => $covered->id, 'supplier_id' => $supplier->id, 'preferred' => true])->save();

        $task = $this->tasks()['zonder-leverancier'] ?? null;
        $this->assertIsArray($task);
        $this->assertSame(1, $task['count']);
        $this->assertSame('/artikelen/voorraad?show=zonder-leverancier', $task['route']);

        $list = $this->getJson('/api/stock?show=zonder-leverancier')->assertOk();
        $this->assertSame(1, $list->json('total'));
        $this->assertSame('A.1', $list->json('data.0.code'));
    }

    public function test_the_task_needs_the_right_voorraad(): void
    {
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->assertArrayNotHasKey('zonder-leverancier', $this->tasks());

    }

    /**
     * The open tasks of the signed-in user by key.
     *
     * @return array<string, mixed>
     */
    private function tasks(): array
    {
        $tasks = $this->getJson('/api/tasks')->assertOk()->json('tasks');
        $byKey = [];
        foreach (is_array($tasks) ? $tasks : [] as $task) {
            if (is_array($task) && is_string($task['key'] ?? null)) {
                $byKey[$task['key']] = $task;
            }
        }

        return $byKey;
    }
}
