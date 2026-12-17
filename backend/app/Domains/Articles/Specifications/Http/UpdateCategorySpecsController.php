<?php

namespace App\Domains\Articles\Specifications\Http;

use App\Domains\Articles\Category;
use App\Domains\Articles\Specifications\CategorySpecAttribute;
use App\Domains\Articles\Specifications\SpecAttribute;
use App\Domains\Articles\Specifications\SpecSchema;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Replaces the own attribute rows of a category and answers the new effective list.
 */
final class UpdateCategorySpecsController
{
    public function __invoke(UpdateCategorySpecsRequest $request, Category $category, SpecSchema $schema, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $rows = $request->rows();
        $types = SpecAttribute::query()->whereIn('id', array_map(static fn (array $row): string => $row['spec_attribute_id'], $rows))->pluck('type', 'id')->all();
        DB::transaction(function () use ($category, $rows, $types): void {
            CategorySpecAttribute::query()->where('category_id', $category->id)
                ->whereNotIn('spec_attribute_id', array_map(static fn (array $row): string => $row['spec_attribute_id'], $rows))->delete();
            foreach ($rows as $row) {
                // Filter classes only apply to numbers.
                $steps = $types[$row['spec_attribute_id']] === SpecAttribute::NUMBER && $row['filter_mode'] === 'steps';
                CategorySpecAttribute::query()->updateOrCreate(
                    ['category_id' => $category->id, 'spec_attribute_id' => $row['spec_attribute_id']],
                    [...$row, 'filter_mode' => $steps ? 'steps' : 'range', 'filter_step' => $steps ? $row['filter_step'] : null],
                );
            }
        });
        $audit->record('articles.category_specs_updated', $actor->id, ['category' => $category->id, 'rows' => count($rows)]);
        $schema->forget();

        return new JsonResponse(['category_id' => $category->id, 'attributes' => $schema->forCategory($category->id)]);
    }
}
