<?php

namespace App\Domains\Team;

use App\Models\User;
use App\Support\Spreadsheet\SpreadsheetException;
use Illuminate\Support\Str;

/**
 * Leaves out sensitive data (ADR 0168) for a user without the right `gegevens.<group>`: fields of JSON answers (through
 * the middleware HideSensitiveFields) and columns of Excel files. Hidden means absent, never null or masked, so a
 * screen can tell "unknown" from "not for you".
 *
 * A field that belongs to a group on every address is in EVERYWHERE; a general name (total_cents, email) only counts on
 * the route names of SCOPED. A new endpoint with such a field: add its name or its route here, and a test in
 * SensitiveDataTest.
 */
final class SensitiveData
{
    public const string PURCHASE = 'gegevens.inkoopprijzen';

    public const string MARGIN = 'gegevens.marges';

    /** What the company earns on a job; brings purchase prices and margins with it. */
    public const string COSTING = 'gegevens.nacalculatie';

    /** The sales price of a single article. */
    public const string ARTICLE_PRICE = 'gegevens.artikelprijzen';

    /** Totals and line amounts of quotes, orders, work orders and invoices, the turnover and the hourly rate. */
    public const string PROJECT = 'gegevens.projectbedragen';

    public const string CONTACT = 'gegevens.klantcontact';

    /** A heading of an Excel file with money in it: a price, value, cost, margin, factor, discount or amount. */
    private const string MONEY_HEADING = '/prijs|waarde|kosten|marge|factor|korting|bedrag/i';

    /** A field of the audit log with money in it, or with the factor or percentage behind it. */
    private const string AUDIT_AMOUNT = '/_(cents|pct|bp)$|^(total|promo_value)$|price_factor|default_factor/';

    /** Stands for every field that ends in `_cents`, except the price of an article: that one has its own right. */
    private const string ANY_AMOUNT = '*_cents';

    /** @var array<string, list<string>> */
    private const array EVERYWHERE = [
        self::PURCHASE => [
            'cost_price_cents', 'cost_cents', 'unit_cost_cents', 'transport_cost_cents', 'landed_cents', 'cost_price', 'transport_cost', 'purchase_cents',
            'old_cost_price_cents', 'new_cost_price_cents', 'current_cost_price_cents', 'freight_cents', 'booked_freight_cents', 'booked_cost_cents',
            'document_cost_cents', 'cost_diff_cents', 'cost_incl_freight_cents', 'used_cost_cents',
            'default_discount_pct', 'extra_cents', 'extra_per_unit_cents', 'order_freight_cents', 'gross_price_cents',
            // With the sale price next to it, the factor gives away the cost price.
            'price_factor', 'default_factor', 'factor_price_cents',
            // The cost price of a composed product (Melding: TAK-0373).
            'parts_cost_price_cents',
        ],
        self::MARGIN => [
            'margin_pct', 'margin_cents', 'margin_bp', 'new_margin_pct', 'profit_cents', 'after_freight_cents', 'after_freight_pct', 'min_margin_bp', 'markup_bp', 'below_cost',
        ],
        self::COSTING => ['hourly_cost_cents', 'cost_rate_cents', 'own_crew', 'own_crew_result', 'helpers', 'crew_prices', 'tempo_pct', 'hired_cents'],
        self::ARTICLE_PRICE => ['sale_price_cents', 'business_price_cents', 'old_sale_price_cents', 'new_sale_price_cents', 'group_price_cents', 'price_tiers', 'article_price_cents', 'article_amount_cents',
            'sale_total_cents', 'parts_sale_price_cents', 'fixed_sale_price_cents', 'total_sale_price_cents'],
        self::PROJECT => ['hourly_rate_cents'],
    ];

    /** @var array<string, list<array{routes: list<string>, fields: list<string>}>> */
    private const array SCOPED = [
        self::PURCHASE => [
            ['routes' => ['purchasing.*', 'webshop.sales-shipments.*', 'webshop.transport-orders.*'], 'fields' => ['total_cents', 'amount_cents', 'declared_cents', 'expected_cents', 'invoiced_cents', 'booked_cents', 'discount_pct']],
            ['routes' => ['stock.*', 'stock-counts.*', 'articles.*', 'webshop.report.*'], 'fields' => ['value_cents', 'value_before_cents', 'value_counted_cents', 'value_difference_cents']],
            ['routes' => ['stock-counts.*'], 'fields' => ['difference_cents', 'booked_cents']],
        ],
        self::ARTICLE_PRICE => [
            ['routes' => ['quotes.articles', 'quotes.article-facts', 'quotes.installation-choices', 'invoices.articles', 'webshop.order-entry.*'], 'fields' => [self::ANY_AMOUNT]],
            ['routes' => ['planner.catalog'], 'fields' => ['price']],
        ],
        self::PROJECT => [
            [
                'routes' => [
                    'webshop.orders.*', 'webshop.order-drafts.*', 'webshop.returns.*', 'webshop.refunds.*', 'webshop.sales-shipments.*', 'webshop.transport-orders.*', 'purchasing.transport-orders.*', 'customers.*', 'quotes.*',
                    'locations', 'locations.*', 'document-chain', 'workorders', 'workorders.*', 'workorders-*', 'worklog', 'worklog.*', 'planning.*', 'service-requests', 'service-requests.*',
                ],
                'fields' => [self::ANY_AMOUNT],
            ],
        ],
        self::CONTACT => [
            [
                'routes' => [
                    'customers.*', 'webshop.orders.*', 'webshop.order-drafts.*', 'webshop.order-entry.*', 'webshop.returns.*', 'webshop.refunds.*', 'webshop.sales-shipments.*',
                    'webshop.transport-orders.*', 'purchasing.transport-orders.*', 'price-agreements.sign-ups', 'price-agreements.sign-ups.*',
                    'workorders', 'workorders.*', 'workorders-*', 'planning.*', 'quotes.*', 'locations', 'locations.*', 'service-requests', 'service-requests.*',
                    'orderpick.orders.*', 'orderpick.backorders', 'plans.*', 'plan-requests.*', 'inquiries.*',
                ],
                'fields' => ['email', 'phone', 'contact_phone', 'contact_email', 'customer_email', 'customer_phone', 'proof_email'],
            ],
            // The address a document or link was mailed to; on purchasing routes that is a supplier or carrier.
            ['routes' => ['quotes.*', 'workorders', 'workorders.*', 'planning.*', 'customers.*'], 'fields' => ['sent_to']],
        ],
    ];

    /**
     * True when this data must stay out of what the user gets. Without a user (jobs, the public shop) nothing is
     * hidden here: that code decides itself. A customer sees own prices and contact details, never cost or margin.
     */
    public static function hides(string $right, ?User $user): bool
    {
        if ($user === null || $user->hasRight($right)) {
            return false;
        }

        return ! $user->isCustomer() || in_array($right, [self::PURCHASE, self::MARGIN, self::COSTING], true);
    }

    /**
     * The field names to leave out of the answer of this route, as a lookup; the entry ANY_AMOUNT is a pattern.
     *
     * @return array<string, true>
     */
    public static function hiddenFields(?User $user, string $route): array
    {
        $hidden = [];
        foreach ([self::PURCHASE, self::MARGIN, self::COSTING, self::ARTICLE_PRICE, self::PROJECT, self::CONTACT] as $right) {
            if (! self::hides($right, $user)) {
                continue;
            }
            $fields = self::EVERYWHERE[$right] ?? [];
            foreach (self::SCOPED[$right] ?? [] as $scope) {
                if (Str::is($scope['routes'], $route)) {
                    array_push($fields, ...$scope['fields']);
                }
            }
            $hidden += array_fill_keys($fields, true);
        }

        return $hidden;
    }

    /**
     * An array without the fields this user does not see, for example the rules of a form: what someone does not see,
     * that person cannot change either. A rule of a hidden list (`helpers.*.name`) goes with the list.
     *
     * @template TValue
     *
     * @param  array<string, TValue>  $values
     * @return array<string, TValue>
     */
    public static function except(array $values, ?User $user, string $route): array
    {
        $hidden = self::hiddenFields($user, $route);

        return array_filter($values, static fn (string $name): bool => ! self::matches($name, $hidden) && ! self::matches(Str::before($name, '.'), $hidden), ARRAY_FILTER_USE_KEY);
    }

    /**
     * The columns a search on customers may look in: a hit on a hidden e-mail address would still confirm whose it is.
     *
     * @param  list<string>  $columns
     * @return list<string>
     */
    public static function searchable(array $columns, ?User $user): array
    {
        return self::hides(self::CONTACT, $user) ? array_values(array_diff($columns, ['email', 'phone'])) : $columns;
    }

    /**
     * The context of an audit entry without the amounts, for someone who does not see them all: an entry can be about any
     * domain, so there is no telling whether an amount in it is a purchase or a sale.
     *
     * @param  array<array-key, mixed>  $context
     * @return array<array-key, mixed>
     */
    public static function auditContext(array $context, ?User $user): array
    {
        if (! self::hides(self::PURCHASE, $user) && ! self::hides(self::PROJECT, $user)) {
            return $context;
        }
        $visible = [];
        foreach ($context as $name => $value) {
            if (! is_string($name) || preg_match(self::AUDIT_AMOUNT, $name) !== 1) {
                $visible[$name] = is_array($value) ? self::auditContext($value, $user) : $value;
            }
        }

        return $visible;
    }

    /**
     * @param  array<string, true>  $hidden
     */
    private static function matches(string $name, array $hidden): bool
    {
        return isset($hidden[$name]) || (isset($hidden[self::ANY_AMOUNT]) && str_ends_with($name, '_cents') && ! in_array($name, self::EVERYWHERE[self::ARTICLE_PRICE], true));
    }

    /**
     * Removes the hidden fields from decoded JSON, at any depth.
     *
     * @param  array<string, true>  $hidden
     */
    public static function strip(mixed $data, array $hidden): mixed
    {
        if (is_array($data)) {
            return array_map(static fn (mixed $item): mixed => self::strip($item, $hidden), $data);
        }
        if (! $data instanceof \stdClass) {
            return $data;
        }
        // The price block of an article: the factor itself and the proposal that follows from the cost price. A plain
        // `factor` elsewhere is the number of units in a packaging.
        if (isset($hidden['factor_price_cents']) && property_exists($data, 'factor_price_cents')) {
            unset($data->factor, $data->proposal);
        }
        foreach (get_object_vars($data) as $name => $value) {
            $name = (string) $name;
            if (self::matches($name, $hidden)) {
                unset($data->{$name});
            } elseif (is_array($value) || $value instanceof \stdClass) {
                $data->{$name} = self::strip($value, $hidden);
            }
        }

        return $data;
    }

    /**
     * The headings with money in a file from someone who works without prices: such a file is refused as a whole, so
     * nobody thinks that a price in it was taken over (Melding: TAK-0350).
     *
     * The heading is also judged by its letters only, because the imports read it that way ("Verkooppr ijs").
     *
     * @param  array<int, string>  $headings
     * @param  list<int>  $priceColumns  indexes of columns the import reads as a price, whatever their heading looks like
     *
     * @throws SpreadsheetException naming the columns to take out
     */
    public static function refuseMoneyColumns(array $headings, ?User $user, array $priceColumns = []): void
    {
        if (! self::hides(self::PURCHASE, $user)) {
            return;
        }
        $found = array_filter($headings, static fn (string $heading, int $index): bool => in_array($index, $priceColumns, true)
            || preg_match(self::MONEY_HEADING, $heading) === 1
            || preg_match(self::MONEY_HEADING, (string) preg_replace('/[^\p{L}]/u', '', $heading)) === 1, ARRAY_FILTER_USE_BOTH);
        if ($found !== []) {
            throw new SpreadsheetException(TeamText::get('import_money_columns', ['columns' => implode(', ', $found)]));
        }
    }

    /**
     * A sheet without the columns with money, for someone who works without prices.
     *
     * @param  array{name: string, header: list<string>, rows: list<list<bool|float|int|string|null>>}  $sheet
     * @return array{name: string, header: list<string>, rows: list<list<bool|float|int|string|null>>}
     */
    public static function withoutMoney(array $sheet, ?User $user): array
    {
        if (! self::hides(self::PURCHASE, $user)) {
            return $sheet;
        }
        $drop = (array) preg_grep(self::MONEY_HEADING, $sheet['header']);

        return [
            'name' => $sheet['name'],
            'header' => array_values(array_diff_key($sheet['header'], $drop)),
            'rows' => array_map(static fn (array $row): array => array_values(array_diff_key($row, $drop)), $sheet['rows']),
        ];
    }

    /**
     * Excel sheets without the columns the user may not see. In a sheet of two columns (label and value) the row with
     * that label goes.
     *
     * @template TSheet of array{name: string, header: list<string>, rows: list<list<bool|float|int|string|null>>}
     *
     * @param  list<TSheet>  $sheets
     * @param  array<string, list<string>>  $labels  per right the labels that belong to it
     * @return list<array{name: string, header: list<string>, rows: list<list<bool|float|int|string|null>>}>
     */
    public static function sheets(array $sheets, array $labels, ?User $user): array
    {
        $hidden = [];
        foreach ($labels as $right => $names) {
            if (self::hides($right, $user)) {
                array_push($hidden, ...$names);
            }
        }
        if ($hidden === []) {
            return $sheets;
        }
        $result = [];
        foreach ($sheets as $sheet) {
            if (count($sheet['header']) === 2) {
                $rows = array_values(array_filter($sheet['rows'], static fn (array $row): bool => ! in_array($row[0] ?? null, $hidden, true)));
                $result[] = ['name' => $sheet['name'], 'header' => $sheet['header'], 'rows' => $rows];

                continue;
            }
            $drop = array_fill_keys(array_keys(array_intersect($sheet['header'], $hidden)), true);
            $result[] = [
                'name' => $sheet['name'],
                'header' => array_values(array_diff_key($sheet['header'], $drop)),
                'rows' => array_map(static fn (array $row): array => array_values(array_diff_key($row, $drop)), $sheet['rows']),
            ];
        }

        return $result;
    }
}
