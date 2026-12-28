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
 * @phpstan-type Overview array{groups: list<GroupRow>, rules: list<RuleRow>, version: string}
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
        $rules = self::rules();

        return ['groups' => $groups, 'rules' => $rules, 'version' => self::version($rules)];
    }

    /**
     * Every rule of the matrix.
     *
     * @return list<RuleRow>
     */
    private static function rules(): array
    {
        $rules = [];
        foreach (PriceGroupRule::query()->select(['price_group_id', 'category_id', 'adjustment_bp'])->orderBy('id')->get() as $rule) {
            $rules[] = ['price_group_id' => $rule->price_group_id, 'category_id' => $rule->category_id, 'adjustment_bp' => $rule->adjustment_bp];
        }

        return $rules;
    }

    /**
     * A mark of the matrix as it is: another value means that somebody changed it.
     *
     * @param  list<RuleRow>  $rules
     */
    private static function version(array $rules): string
    {
        $lines = array_map(static fn (array $rule): string => implode('|', $rule), $rules);
        sort($lines);

        return hash('sha256', implode("\n", $lines));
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
        DB::transaction(function () use ($group, $name, $old): void {
            $group->forceFill(['name' => $name])->save();
            self::followWholesale($group->id, PriceGroup::isWholesaleName($old), PriceGroup::isWholesaleName($name));
        });
        $this->audit->record('prijsafspraken.group_renamed', $actorId, ['group' => $group->id, 'from' => $old, 'to' => $name]);
    }

    /**
     * The name of the group decides the wholesale mark of its business customers (the /groothandel/ window and the
     * quantity tiers). When that changes, the customers follow; otherwise a mark set by hand stays as it is.
     */
    private static function followWholesale(string $groupId, bool $was, bool $becomes): void
    {
        if ($was !== $becomes) {
            Customer::query()->where('price_group_id', $groupId)->where('customer_group', Customer::BUSINESS)->update(['wholesale' => $becomes]);
        }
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
            self::followWholesale($group->id, PriceGroup::isWholesaleName($group->name), PriceGroup::isWholesaleGroup($moveTo));
            $moved = Customer::query()->where('price_group_id', $group->id)->update(['price_group_id' => $moveTo]);
            $group->delete();

            return $moved;
        });
        $this->audit->record('prijsafspraken.group_deleted', $actorId, ['group' => $group->id, 'name' => $group->name, 'moved_to' => $moveTo, 'customers' => $moved]);

        return $moved;
    }

    /**
     * Replaces every rule of the matrix in one transaction. Returns false, and changes nothing, when the matrix is no longer
     * the one the page loaded (Melding: TAK-0525); without a version it is not checked.
     *
     * @param  list<RuleRow>  $rules
     */
    public function saveRules(array $rules, ?string $version, string $actorId): bool
    {
        $saved = DB::transaction(function () use ($rules, $version): bool {
            // One save at a time: a second one waits here and then sees the new matrix.
            PriceGroup::query()->select('id')->orderBy('id')->lockForUpdate()->get();
            if ($version !== null && $version !== self::version(self::rules())) {
                return false;
            }
            PriceGroupRule::query()->delete();
            foreach ($rules as $rule) {
                $row = new PriceGroupRule;
                $row->forceFill($rule)->save();
            }

            return true;
        });
        if ($saved) {
            $this->audit->record('prijsafspraken.matrix_saved', $actorId, ['rules' => count($rules)]);
        }

        return $saved;
    }
}
