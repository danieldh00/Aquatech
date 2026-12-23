<?php

namespace App\Domains\Webshop\ShippingClasses;

use App\Domains\Settings\Settings;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The shipping classes of the tenant (Melding: TAK-0080, ADR 0152): the list in order, the start set the first time
 * the list is opened, replacing the whole list from the screen, and the default class per article category. A class
 * can have limits (weight, girth, length) for the automatic choice per article (TAK-0153, AutoClass).
 *
 * @phpstan-type ClassRow array{id: string, name: string, sort: int, rate_cents: int, free_private_cents: int|null, free_business_cents: int|null, free_wholesale_cents: int|null, pickup_only: bool, island_rule: string, island_surcharge_cents: int, max_weight_grams: int|null, max_girth_mm: int|null, max_length_mm: int|null}
 * @phpstan-type ClassInput array{id?: string|null, name: string, rate_cents: int, free_private_cents: int|null, free_business_cents: int|null, free_wholesale_cents: int|null, pickup_only: bool, island_rule: string, island_surcharge_cents: int, max_weight_grams?: int|null, max_girth_mm?: int|null, max_length_mm?: int|null}
 * @phpstan-type CategoryRow array{id: string, parent_id: string|null, level: int, sort: int, name: string, shipping_class_id: string|null}
 */
final class ShippingClasses
{
    /** Set once the start set was created, so a list the administrator emptied stays empty. */
    public const string SEEDED_KEY = 'shippingClassesSeeded';

    public const int MAX_CLASSES = 30;

    /**
     * The start set from the request (example amounts the administrator replaces with the real ones). Free-shipping
     * thresholds per customer type: private, business, wholesale.
     */
    private const array START_SET = [
        ['Doos/rol (DPD)', 740, 15000, 30000, 75000, false, ShippingClass::ISLAND_SURCHARGE, 1000],
        ['Losse bulk', 3500, 50000, 75000, 100000, false, ShippingClass::ISLAND_SURCHARGE, 2500],
        ['Europallet', 6500, null, 150000, 150000, false, ShippingClass::ISLAND_NONE, 0],
        ['Blokpallet', 7500, null, 150000, 150000, false, ShippingClass::ISLAND_NONE, 0],
        ['Lengtetransport', 9500, null, null, 200000, false, ShippingClass::ISLAND_NONE, 0],
        ['Alleen afhalen', 0, null, null, null, true, ShippingClass::ISLAND_NORMAL, 0],
    ];

    public function __construct(private readonly Settings $settings, private readonly Tenancy $tenancy) {}

    /**
     * The classes in order (light to heavy). The first time, the start set is created.
     *
     * @return list<ClassRow>
     */
    public function all(): array
    {
        $rows = $this->rows();
        if ($rows === [] && ! $this->settings->bool(self::SEEDED_KEY)) {
            DB::transaction(function (): void {
                // Two first visits at once: the second waits here and then sees the marker.
                DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['shipping_classes:seed:'.$this->tenancy->id()]);
                if ($this->settings->bool(self::SEEDED_KEY) || ShippingClass::query()->exists()) {
                    return;
                }
                foreach (self::START_SET as $index => [$name, $rate, $private, $business, $wholesale, $pickup, $island, $surcharge]) {
                    $class = new ShippingClass;
                    $class->forceFill([
                        'name' => $name, 'sort' => $index, 'rate_cents' => $rate, 'free_private_cents' => $private,
                        'free_business_cents' => $business, 'free_wholesale_cents' => $wholesale, 'pickup_only' => $pickup,
                        'island_rule' => $island, 'island_surcharge_cents' => $surcharge,
                    ])->save();
                }
                $this->settings->set(self::SEEDED_KEY, true);
            });
            $rows = $this->rows();
        }

        return $rows;
    }

    /**
     * The stored classes in order, without creating the start set (for calculating).
     *
     * @return list<ClassRow>
     */
    public function rows(): array
    {
        return array_values(ShippingClass::query()->orderBy('sort')->orderBy('name')
            ->get(['id', 'name', 'sort', 'rate_cents', 'free_private_cents', 'free_business_cents', 'free_wholesale_cents', 'pickup_only', 'island_rule', 'island_surcharge_cents', 'max_weight_grams', 'max_girth_mm', 'max_length_mm'])
            ->map(static fn (ShippingClass $class): array => self::rowOf($class))->all());
    }

    /**
     * Replaces the whole list: a known id is updated, a missing id is created, a class that is no longer in the list is
     * deleted (its references on articles, packagings and categories become empty). The order of the list is the
     * weight. Returns the names of the deleted classes and the new list.
     *
     * @param  list<ClassInput>  $classes
     * @return array{classes: list<ClassRow>, deleted: list<string>}
     */
    public function replace(array $classes): array
    {
        return DB::transaction(function () use ($classes): array {
            $existing = ShippingClass::query()->lockForUpdate()->get(['id', 'name'])->keyBy('id');
            $kept = [];
            foreach ($classes as $index => $input) {
                $id = $input['id'] ?? null;
                $class = is_string($id) ? $existing->get($id) : null;
                $class ??= new ShippingClass;
                $class->forceFill([
                    'name' => trim($input['name']),
                    'sort' => $index,
                    'rate_cents' => $input['rate_cents'],
                    'free_private_cents' => $input['free_private_cents'],
                    'free_business_cents' => $input['free_business_cents'],
                    'free_wholesale_cents' => $input['free_wholesale_cents'],
                    'pickup_only' => $input['pickup_only'],
                    'island_rule' => $input['island_rule'],
                    'island_surcharge_cents' => $input['island_rule'] === ShippingClass::ISLAND_SURCHARGE ? $input['island_surcharge_cents'] : 0,
                    'max_weight_grams' => $input['max_weight_grams'] ?? null,
                    'max_girth_mm' => $input['max_girth_mm'] ?? null,
                    'max_length_mm' => $input['max_length_mm'] ?? null,
                ])->save();
                $kept[] = $class->id;
            }
            $goneIds = [];
            $goneNames = [];
            foreach ($existing as $row) {
                if (! in_array($row->id, $kept, true)) {
                    $goneIds[] = $row->id;
                    $goneNames[] = $row->name;
                }
            }
            if ($goneIds !== []) {
                $this->forgetClasses($goneIds);
                ShippingClass::query()->whereKey($goneIds)->delete();
            }
            $this->settings->set(self::SEEDED_KEY, true);

            return ['classes' => $this->rows(), 'deleted' => $goneNames];
        });
    }

    /**
     * The article categories (not archived) with their own default class, by level; the screen puts them in tree order.
     *
     * @return list<CategoryRow>
     */
    public function categories(): array
    {
        return array_values(DB::table('item_categories')
            ->where('tenant_id', $this->tenancy->id())
            ->whereNull('archived_at')
            ->orderBy('level')->orderBy('sort')->orderBy('name')
            ->get(['id', 'parent_id', 'level', 'sort', 'name', 'shipping_class_id'])
            ->map(static function (object $row): array {
                /** @var object{id: string, parent_id: string|null, level: int|string, sort: int|string, name: string, shipping_class_id: string|null} $row */
                return [
                    'id' => $row->id,
                    'parent_id' => $row->parent_id,
                    'level' => (int) $row->level,
                    'sort' => (int) $row->sort,
                    'name' => $row->name,
                    'shipping_class_id' => $row->shipping_class_id,
                ];
            })->all());
    }

    /**
     * Sets the default class of categories; only the given categories change, one query per class. An unknown or
     * archived category is skipped.
     *
     * @param  array<string, string|null>  $classByCategory  category id => class id or null (= follows the category above)
     * @return int the number of categories that changed
     */
    public function setCategoryClasses(array $classByCategory): int
    {
        $byClass = [];
        foreach ($classByCategory as $categoryId => $classId) {
            $byClass[$classId ?? ''][] = $categoryId;
        }
        $changed = 0;
        foreach ($byClass as $classId => $categoryIds) {
            $target = $classId === '' ? null : $classId;
            $changed += DB::table('item_categories')
                ->where('tenant_id', $this->tenancy->id())
                ->whereNull('archived_at')
                ->whereIn('id', $categoryIds)
                ->where(static fn (Builder $query): Builder => $target === null ? $query->whereNotNull('shipping_class_id') : $query->whereNull('shipping_class_id')->orWhere('shipping_class_id', '<>', $target))
                ->update(['shipping_class_id' => $target]);
        }

        return $changed;
    }

    /**
     * Whether every id is a class of this tenant.
     *
     * @param  list<string>  $ids
     */
    public function known(array $ids): bool
    {
        $ids = array_values(array_unique($ids));

        return $ids === [] || ShippingClass::query()->whereKey($ids)->count() === count($ids);
    }

    /**
     * @return ClassRow
     */
    public static function rowOf(ShippingClass $class): array
    {
        return [
            'id' => $class->id,
            'name' => $class->name,
            'sort' => $class->sort,
            'rate_cents' => $class->rate_cents,
            'free_private_cents' => $class->free_private_cents,
            'free_business_cents' => $class->free_business_cents,
            'free_wholesale_cents' => $class->free_wholesale_cents,
            'pickup_only' => $class->pickup_only,
            'island_rule' => $class->island_rule,
            'island_surcharge_cents' => $class->island_surcharge_cents,
            'max_weight_grams' => $class->max_weight_grams,
            'max_girth_mm' => $class->max_girth_mm,
            'max_length_mm' => $class->max_length_mm,
        ];
    }

    /**
     * Clears quantity switches of deleted classes (both fields) and removes deleted classes from the packaging classes of
     * the articles (a jsonb map, so no foreign key does it); the foreign keys clear the article class and category default.
     *
     * @param  list<string>  $classIds
     */
    private function forgetClasses(array $classIds): void
    {
        DB::table('articles')->where('tenant_id', $this->tenancy->id())->whereIn('shipping_switch_class_id', $classIds)
            ->update(['shipping_switch_qty' => null, 'shipping_switch_class_id' => null]);
        DB::update(
            "update articles set shipping_packaging_classes = (select coalesce(jsonb_object_agg(entry.key, entry.value), '{}'::jsonb) from jsonb_each_text(shipping_packaging_classes) entry where entry.value <> all(?::text[]))
             where tenant_id = ? and exists (select 1 from jsonb_each_text(shipping_packaging_classes) used where used.value = any(?::text[]))",
            ['{'.implode(',', $classIds).'}', $this->tenancy->id(), '{'.implode(',', $classIds).'}'],
        );
    }
}
