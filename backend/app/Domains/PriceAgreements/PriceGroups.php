<?php

namespace App\Domains\PriceAgreements;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Customer;
use Illuminate\Support\Facades\DB;

/**
 * Managing the price groups and the matrix of Beheer > Prijsafspraken (ADR 0150): add, rename, delete (moving the
 * customers first) and replacing all group rules at once.
 *
 * @phpstan-type GroupRow array{id: string, name: string, sort: int, customer_count: int}
 * @phpstan-type RuleRow array{price_group_id: string, category_id: string, adjustment_bp: int}
 * @phpstan-type Overview array{groups: list<GroupRow>, rules: list<RuleRow>}
 */
final class PriceGroups
{
    public function __construct(private readonly AuditLog $audit) {}

    /**
     * Every group with its number of customers, and every rule of the matrix.
     *
     * @return Overview
     */
    public function overview(): array
    {
        $counts = Customer::query()->whereNotNull('price_group_id')
            ->selectRaw('price_group_id, count(*) as total')->groupBy('price_group_id')
            ->pluck('total', 'price_group_id');
        $groups = [];
        foreach (PriceGroup::query()->select(['id', 'name', 'sort'])->orderBy('sort')->orderBy('name')->get() as $group) {
            $count = $counts->get($group->id);
            $groups[] = ['id' => $group->id, 'name' => $group->name, 'sort' => $group->sort, 'customer_count' => is_numeric($count) ? (int) $count : 0];
        }
        $rules = [];
        foreach (PriceGroupRule::query()->select(['price_group_id', 'category_id', 'adjustment_bp'])->orderBy('id')->get() as $rule) {
            $rules[] = ['price_group_id' => $rule->price_group_id, 'category_id' => $rule->category_id, 'adjustment_bp' => $rule->adjustment_bp];
        }

        return ['groups' => $groups, 'rules' => $rules];
    }

    /** Whether another group already has this name (case-insensitive). */
    public static function nameTaken(string $name, ?string $exceptId = null): bool
    {
        return PriceGroup::query()->whereRaw('lower(name) = lower(?)', [$name])
            ->when($exceptId !== null, fn ($query) => $query->where('id', '<>', $exceptId))
            ->exists();
    }

    public function create(string $name, string $actorId): PriceGroup
    {
        $group = new PriceGroup;
        $group->forceFill(['name' => $name, 'sort' => self::nextSort()])->save();
        $this->audit->record('prijsafspraken.group_created', $actorId, ['group' => $group->id, 'name' => $name]);

        return $group;
    }

    private static function nextSort(): int
    {
        $max = PriceGroup::query()->max('sort');

        return (is_numeric($max) ? (int) $max : 0) + 1;
    }

    public function rename(PriceGroup $group, string $name, string $actorId): void
    {
        $old = $group->name;
        $group->forceFill(['name' => $name])->save();
        $this->audit->record('prijsafspraken.group_renamed', $actorId, ['group' => $group->id, 'from' => $old, 'to' => $name]);
    }

    public function customerCount(PriceGroup $group): int
    {
        return Customer::query()->where('price_group_id', $group->id)->count();
    }

    /**
     * Deletes a group; its customers move to another group first (or to no group when $moveTo is null).
     */
    public function delete(PriceGroup $group, ?string $moveTo, string $actorId): int
    {
        $moved = DB::transaction(function () use ($group, $moveTo): int {
            $moved = Customer::query()->where('price_group_id', $group->id)->update(['price_group_id' => $moveTo]);
            $group->delete();

            return $moved;
        });
        $this->audit->record('prijsafspraken.group_deleted', $actorId, ['group' => $group->id, 'name' => $group->name, 'moved_to' => $moveTo, 'customers' => $moved]);

        return $moved;
    }

    /**
     * Replaces every rule of the matrix in one transaction.
     *
     * @param  list<RuleRow>  $rules
     */
    public function saveRules(array $rules, string $actorId): void
    {
        DB::transaction(function () use ($rules): void {
            PriceGroupRule::query()->delete();
            foreach ($rules as $rule) {
                $row = new PriceGroupRule;
                $row->forceFill($rule)->save();
            }
        });
        $this->audit->record('prijsafspraken.matrix_saved', $actorId, ['rules' => count($rules)]);
    }
}
