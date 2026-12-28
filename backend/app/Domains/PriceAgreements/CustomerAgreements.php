<?php

namespace App\Domains\PriceAgreements;

use App\Domains\Articles\Article;
use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Customer;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * The Prijsafspraken block on the customer card (ADR 0150): the price group of a business customer and the custom
 * agreements that go before it, each with what the group alone would give for comparison.
 *
 * @phpstan-type AgreementRow array{id: string, target: string, category_id: string|null, article_id: string|null, article_code: string|null, article_name: string|null, kind: string, value_bp: int|null, net_price_cents: int|null, project: string|null, valid_until: string|null, note: string|null, expired: bool, group_bp: int|null, group_price_cents: int|null}
 * @phpstan-type AgreementInput array{category_id: string|null, article_id: string|null, kind: string, value_bp: int|null, net_price_cents: int|null, project: string|null, valid_until: string|null, note: string|null}
 * @phpstan-type CardData array{price_group_id: string|null, groups: list<array{id: string, name: string}>, agreements: list<AgreementRow>}
 */
final class CustomerAgreements
{
    /** Most agreement lines per customer. */
    public const int MAX_LINES = 200;

    public function __construct(private readonly PriceAgreementDirectory $directory, private readonly AuditLog $audit) {}

    /**
     * @return CardData
     */
    public function card(Customer $customer, string $today): array
    {
        $groups = [];
        foreach (PriceGroup::query()->select(['id', 'name'])->orderBy('sort')->orderBy('name')->get() as $group) {
            $groups[] = ['id' => $group->id, 'name' => $group->name];
        }
        $groupOnly = $this->directory->rulesFor(null, $customer->price_group_id, $today);

        $agreements = CustomerPriceAgreement::query()
            ->select(['id', 'category_id', 'article_id', 'kind', 'value_bp', 'net_price_cents', 'project', 'valid_until', 'note'])
            ->where('customer_id', $customer->id)->orderBy('created_at')->orderBy('id')->get();
        $articleIds = array_values(array_filter($agreements->pluck('article_id')->all(), 'is_string'));
        $articles = $this->articles($articleIds);

        $rows = [];
        foreach ($agreements as $agreement) {
            $article = $agreement->article_id === null ? null : ($articles[$agreement->article_id] ?? null);
            $groupBp = null;
            $groupPrice = null;
            if ($article !== null) {
                $groupPrice = $groupOnly->resolve($article['id'], $article['category_id'], $article['no_customer_discount'], $article['business_price_cents'])
                    ->settle($article['sale_price_cents'])['price_cents'];
            } elseif ($agreement->category_id !== null) {
                $resolution = $groupOnly->resolve('', $agreement->category_id, false, null);
                $groupBp = $resolution->source === Resolution::GROUP ? $resolution->adjustment?->percentBp : null;
            }
            $validUntil = $agreement->valid_until?->toDateString();
            $rows[] = [
                'id' => $agreement->id,
                'target' => $agreement->article_id === null ? 'categorie' : 'artikel',
                'category_id' => $agreement->category_id,
                'article_id' => $agreement->article_id,
                'article_code' => $article['code'] ?? null,
                'article_name' => $article['name'] ?? null,
                'kind' => $agreement->kind,
                'value_bp' => $agreement->value_bp,
                'net_price_cents' => $agreement->net_price_cents,
                'project' => $agreement->project,
                'valid_until' => $validUntil,
                'note' => $agreement->note,
                'expired' => $validUntil !== null && $validUntil < $today,
                'group_bp' => $groupBp,
                'group_price_cents' => $groupPrice,
            ];
        }

        return ['price_group_id' => $customer->price_group_id, 'groups' => $groups, 'agreements' => $rows];
    }

    /**
     * Saves the price group and replaces every agreement of the customer in one transaction.
     *
     * @param  list<AgreementInput>  $agreements
     */
    public function save(Customer $customer, ?string $priceGroupId, array $agreements, string $actorId): void
    {
        DB::transaction(function () use ($customer, $priceGroupId, $agreements): void {
            // A new group decides the wholesale mark (the /groothandel/ window); an unchanged group leaves a hand-set mark alone.
            $changes = $customer->price_group_id === $priceGroupId ? [] : ['wholesale' => PriceGroup::isWholesaleGroup($priceGroupId) && $customer->customer_group === Customer::BUSINESS];
            Customer::query()->whereKey($customer->id)->update(['price_group_id' => $priceGroupId, ...$changes]);
            CustomerPriceAgreement::query()->where('customer_id', $customer->id)->delete();
            foreach ($agreements as $input) {
                $row = new CustomerPriceAgreement;
                $row->forceFill(['customer_id' => $customer->id, ...$input])->save();
            }
        });
        $this->audit->record('prijsafspraken.customer_saved', $actorId, [
            'customer' => $customer->id, 'price_group' => $priceGroupId, 'agreements' => count($agreements),
        ]);
    }

    /**
     * The articles the price rules need, by id: own category or that of the article group, prices and Kostprijs
     * (purchase plus inbound transport).
     *
     * @param  list<string>  $ids
     * @return array<string, array{id: string, code: string, name: string, category_id: string|null, sale_price_cents: int, business_price_cents: int|null, landed_cost_cents: int|null, no_customer_discount: bool}>
     */
    public function articles(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = Article::query()
            ->select(['id', 'code', 'name', 'category_id', 'group_id', 'sale_price_cents', 'business_price_cents', 'cost_price_cents', 'transport_cost_cents', 'no_customer_discount'])
            ->whereIn('id', $ids)->get();
        $groupIds = array_values(array_unique(array_filter($rows->pluck('group_id')->all(), 'is_string')));
        $groupCategory = $groupIds === [] ? [] : Article::query()->whereIn('id', $groupIds)->pluck('category_id', 'id')->all();

        $articles = [];
        foreach ($rows as $row) {
            $category = $row->category_id ?? ($row->group_id === null ? null : ($groupCategory[$row->group_id] ?? null));
            $articles[$row->id] = [
                'id' => $row->id,
                'code' => $row->code,
                'name' => $row->name,
                'category_id' => is_string($category) ? $category : null,
                'sale_price_cents' => (int) $row->sale_price_cents,
                'business_price_cents' => $row->business_price_cents,
                'landed_cost_cents' => Article::landedCost($row->cost_price_cents, $row->transport_cost_cents),
                'no_customer_discount' => $row->no_customer_discount,
            ];
        }

        return $articles;
    }

    /** Margin in basis points of the sale price, or null without a cost price or price. */
    public static function marginBp(int $priceCents, ?int $costCents): ?int
    {
        if ($costCents === null || $priceCents <= 0) {
            return null;
        }

        return Money::mulDiv($priceCents - $costCents, Money::WHOLE_BP, $priceCents);
    }
}
