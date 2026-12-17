<?php

use App\Domains\Articles\ShopCategoryTree;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Categories in five levels and the webshop tree in the backoffice (Melding: TAK-0140).
 *
 * - The level check of item_categories goes from 1-3 to 1-5, so the webshop menu fits one-on-one.
 * - For every organisation that uses the webshop, `ShopCategoryTree` builds the categories from the menu the shop
 *   shows, merges the existing ones with the same name and places every article without category where the shop
 *   shows it today. What it changed is kept in category_tree_imports, so `down()` puts everything back exactly.
 *
 * Safe to run on an empty database (tests): without webshop data nothing happens.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table item_categories drop constraint item_categories_level_check');
        DB::statement('alter table item_categories add constraint item_categories_level_check check (level between 1 and 5 and ((level = 1) = (parent_id is null)))');

        Schema::create('category_tree_imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            // What the import changed: created categories, earlier state of changed ones, placed articles.
            $table->jsonb('undo');
            $table->timestampsTz();

            $table->index(['tenant_id', 'created_at']);
        });

        $tree = new ShopCategoryTree;
        foreach (DB::table('tenants')->orderBy('created_at')->pluck('id') as $tenantId) {
            $tenantId = is_scalar($tenantId) ? (string) $tenantId : '';
            if ($tenantId === '' || ! $tree->applies($tenantId)) {
                continue;
            }
            DB::transaction(function () use ($tree, $tenantId): void {
                $result = $tree->apply($tenantId, $tree->menuRoots($tenantId));
                DB::table('category_tree_imports')->insert([
                    'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId,
                    'undo' => json_encode($result['undo'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                Log::info('Webshop category tree built (TAK-0140).', [
                    'tenant' => $tenantId, 'categories' => $result['categories'], 'created' => $result['created'],
                    'placed' => $result['placed'], 'unplaced' => $result['unplaced'],
                ]);
            });
        }
    }

    public function down(): void
    {
        $tree = new ShopCategoryTree;
        foreach (DB::table('category_tree_imports')->orderByDesc('created_at')->get(['tenant_id', 'undo']) as $row) {
            $undo = json_decode(is_string($row->undo) ? $row->undo : '{}', true);
            if (is_array($undo)) {
                /** @var array{created: list<string>, categories: list<array{id: string, parent_id: string|null, level: int, name: string, sort: int, archived_at: string|null}>, articles: list<string>} $undo */
                $tree->undo(is_scalar($row->tenant_id) ? (string) $row->tenant_id : '', $undo + ['created' => [], 'categories' => [], 'articles' => []]);
            }
        }
        Schema::dropIfExists('category_tree_imports');

        // Categories made deeper than three levels after this migration are moved up is not possible without losing
        // the tree; refuse instead of breaking the check.
        if (DB::table('item_categories')->where('level', '>', 3)->exists()) {
            throw new RuntimeException('Categories deeper than three levels exist; remove them before rolling back TAK-0140.');
        }
        DB::statement('alter table item_categories drop constraint item_categories_level_check');
        DB::statement('alter table item_categories add constraint item_categories_level_check check (level between 1 and 3 and ((level = 1) = (parent_id is null)))');
    }
};
