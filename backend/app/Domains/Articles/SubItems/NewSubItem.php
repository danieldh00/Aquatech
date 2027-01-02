<?php

namespace App\Domains\Articles\SubItems;

use App\Domains\Articles\Article;
use App\Domains\Articles\PriceFactors;
use App\Domains\Articles\PumpCurves\NewSubItemCurves;
use Illuminate\Support\Facades\DB;

/**
 * Makes a sub-article of an article group: it takes over unit, VAT, revenue group, category, kind and price mode of the
 * group, and a copy of its webshop text (TAK-0159). A pump also gets its curve from the PDF of the group (TAK-0668).
 */
final class NewSubItem
{
    public function __construct(private readonly PriceFactors $prices, private readonly SubItemInheritance $inheritance, private readonly NewSubItemCurves $curves) {}

    /**
     * @param  array{code: string, name: string, sub_values: array<string, string>, cost_price_cents?: int|null, sale_price_cents?: int|null}  $own  what is its own
     * @param  list<array{name: string, values: list<string>}>|callable(Article): list<array{name: string, values: list<string>}>  $options  the options of the group with the values of this one, or how to grow them
     */
    public function create(Article $group, array $own, array|callable $options, string $actorId): Article
    {
        $cost = $own['cost_price_cents'] ?? null;
        $sub = new Article;
        $sub->forceFill([
            'code' => $own['code'],
            'name' => $own['name'],
            'unit' => $group->unit,
            'vat_rate' => $group->vat_rate,
            'revenue_group' => $group->revenue_group,
            'category_id' => $group->category_id,
            'main_group_id' => $group->main_group_id,
            'sub_group_id' => $group->sub_group_id,
            'group_id' => $group->id,
            'sub_values' => $own['sub_values'],
            'price_mode' => $cost !== null ? $group->price_mode : Article::PRICE_FIXED,
            'price_factor' => $group->price_factor,
            'stock_managed' => $group->stock_managed,
            'cost_price_cents' => $cost,
            'sale_price_cents' => $own['sale_price_cents'] ?? null,
            'archived_at' => $group->archived_at,
        ]);
        // The sub-article and its factor price are saved together.
        DB::transaction(function () use ($sub, $group, $options, $actorId): void {
            // Re-read the group under a lock, so two sub-articles added at once keep each other's new values.
            $locked = Article::query()->lockForUpdate()->findOrFail($group->id);
            $locked->options = is_callable($options) ? $options($locked) : $options;
            $locked->save();
            $sub->save();
            $this->inheritance->apply($group, $sub);
            $this->prices->reprice($actorId, 'artikel', [$sub->id], direct: true);
            $this->curves->fillLater($group, $sub->id);
        });

        return $sub;
    }
}
