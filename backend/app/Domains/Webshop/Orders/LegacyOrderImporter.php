<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Stock\LegacyStockImport;
use App\Support\Legacy\LegacyLinks;
use App\Support\Legacy\LegacySchema;
use App\Support\Money;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Copies the webshop orders of the old app (table `web_orders`, everything in a JSON column `data`, amounts in
 * euros as decimals) into the order tables of this app: `web_orders`, `web_order_lines` and `web_order_payments`
 * (ADR 0046, ADR 0049). The old database is only read.
 *
 * Ids and numbers stay the same, so mails, links and bookmarks keep working. Amounts become whole cents; the total of
 * the old order is leading (it is what the customer saw), so a line that cannot be copied never changes it.
 * Customers (same id as in the old app, see `klanten:import-oud`) and articles (same id, else code or old number, see
 * `artikelen:import-oud`) are linked when they are here; otherwise the order keeps its name, email and the code and
 * name on its lines, and a later run links them (`orders_relinked`).
 *
 * Safe to run again: an order that is here (same id) is never overwritten, only linked to a customer or article that
 * was missing before. Online orders without a usable payment id are copied without a payment (`payments_missing`). Not copied: the history, shipments and tracking, return and refund data, the dropshipping slip,
 * and the company name next to the contact name (those belong to the later chapters of the webshop and to the invoices).
 */
final class LegacyOrderImporter
{
    /** Orders per chunk read from the old database. */
    private const int CHUNK = 200;

    /** Statuses of the old app that no longer exist: 'afgerond' (completed) is shipped here. */
    private const array STATUS_MAP = ['nieuw' => WebOrder::NEW, 'verzonden' => WebOrder::SHIPPED, 'afgerond' => WebOrder::SHIPPED, 'geannuleerd' => WebOrder::CANCELLED];

    /** Mollie status per pay status of the old app. Open attempts are imported as expired: nothing is "running" here. */
    private const array PROVIDER_STATUS = [WebOrder::PAY_PAID => 'paid', WebOrder::PAY_FAILED => 'failed', WebOrder::PAY_EXPIRED => 'expired', WebOrder::PAY_OPEN => 'expired'];

    public function __construct(private readonly CustomerDirectory $customers, private readonly ArticleDirectory $articles, private readonly SkippedOrderStock $skippedStock, private readonly LegacyStockImport $stock, private readonly Tenancy $tenancy) {}

    /**
     * @return array<string, int> counts of what happened, for the report
     */
    public function run(LegacySchema $legacy, string $tenantId, bool $dryRun = false): array
    {
        $counts = [
            'orders_found' => 0, 'orders_created' => 0, 'orders_existing' => 0, 'orders_relinked' => 0, 'orders_unreadable' => 0, 'number_clashes' => 0,
            'customers_unlinked' => 0, 'guest_links_dropped' => 0, 'lines' => 0, 'lines_dropped' => 0, 'lines_fractional' => 0, 'lines_unlinked' => 0,
            'payments' => 0, 'payments_dropped' => 0, 'payments_missing' => 0, 'reservations_released' => 0,
            'links_restored' => 0, 'reservations_restored' => 0,
        ];

        DB::beginTransaction();
        try {
            $this->copy($legacy, $tenantId, $counts);
            // Reservations, purchase orders and invoices that came over before the orders get their link now (Melding: TAK-0199).
            $counts['links_restored'] = LegacyLinks::restore($legacy, $tenantId, $this->tenancy->id());
            $counts['reservations_restored'] = $this->stock->restoreReservations($legacy, $tenantId);
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        return $counts;
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function copy(LegacySchema $legacy, string $tenantId, array &$counts): void
    {
        /** @var array<string, string|null> $existing id => customer id of the orders that are here */
        $existing = WebOrder::query()->pluck('customer_id', 'id')->all();
        $numbers = [];
        foreach (WebOrder::query()->pluck('number') as $number) {
            $numbers[$this->str($number)] = true;
        }
        $hashes = [];
        foreach (WebOrder::query()->whereNotNull('guest_token_hash')->pluck('guest_token_hash') as $hash) {
            $hashes[$this->str($hash)] = 1;
        }
        $seen = [];
        /** @var list<string> $skipped orders that are not here after this run (unreadable, number clash) */
        $skipped = [];

        $legacy->table('web_orders')->where('tenant_id', $tenantId)
            ->select(['id', 'number', 'user_id', 'status', 'customer_name', 'email', 'total', 'data', 'archived_at', 'created_at', 'updated_at'])
            ->chunkById(self::CHUNK, function ($rows) use (&$existing, &$numbers, &$hashes, &$seen, &$skipped, &$counts): void {
                $decoded = [];
                foreach ($rows as $object) {
                    $row = $this->map((array) $object);
                    $counts['orders_found']++;
                    $data = $this->data($row['data'] ?? null);
                    if ($data === null) {
                        $counts['orders_unreadable']++;
                        $skipped[] = $this->str($row['id'] ?? '');

                        continue;
                    }
                    $decoded[$this->str($row['id'] ?? '')] = [$row, $data];
                }
                $customers = $this->customers->known(array_values(array_filter(array_map(fn (array $pair): string => $this->str($pair[0]['user_id'] ?? ''), $decoded))));
                $articles = $this->resolveArticles($decoded);

                foreach ($decoded as $id => [$row, $data]) {
                    $seen[] = $id;
                    $customerId = $this->str($row['user_id'] ?? '');
                    $customerId = isset($customers[$customerId]) ? $customerId : null;
                    if (array_key_exists($id, $existing)) {
                        $counts['orders_existing']++;
                        if ($existing[$id] === null && $customerId !== null) {
                            WebOrder::query()->whereKey($id)->whereNull('guest_token_hash')->update(['customer_id' => $customerId]);
                            $existing[$id] = $customerId;
                            $counts['orders_relinked']++;
                        }

                        continue;
                    }
                    $number = mb_substr($this->str($row['number'] ?? ''), 0, 20);
                    if ($number === '' || isset($numbers[$number])) {
                        $counts['number_clashes']++;
                        $skipped[] = $id;

                        continue;
                    }
                    if ($customerId === null && $this->str($row['user_id'] ?? '') !== '') {
                        $counts['customers_unlinked']++;
                    }
                    $this->createOrder($row, $data, $customerId, $articles, $hashes, $counts);
                    $existing[$id] = $customerId;
                    $numbers[$number] = true;
                }
            }, 'id');

        $this->relinkArticles($seen, $counts);
        // The stock import copied their reservations; without the order they would hold stock for ever.
        $counts['reservations_released'] = $this->skippedStock->release($skipped);
    }

    /**
     * Creates the order, its lines and its payment attempts.
     *
     * @param  array<string, mixed>  $row  the old row
     * @param  array<string, mixed>  $data  the decoded `data`
     * @param  array<string, array{id: string}>  $articles  article per old item id (`id:<id>`) or code (`code:<CODE>`)
     * @param  array<string, int>  $hashes
     * @param  array<string, int>  $counts
     */
    private function createOrder(array $row, array $data, ?string $customerId, array $articles, array &$hashes, array &$counts): void
    {
        $createdAt = $this->moment(($row['created_at'] ?? null)) ?? CarbonImmutable::now();
        $updatedAt = $this->moment(($row['updated_at'] ?? null)) ?? $createdAt;
        $contact = $this->map($data['customer'] ?? null);
        $name = $this->text($contact['name'] ?? null, 160) ?? $this->text(($row['customer_name'] ?? null), 160) ?? 'Onbekend';
        $company = $this->text($contact['company'] ?? null, 120);
        $email = mb_strtolower($this->text($contact['email'] ?? null, 254) ?? $this->text(($row['email'] ?? null), 254) ?? '');

        $business = ($data['customerGroup'] ?? '') === 'zakelijk';
        $lines = $this->lines($data['lines'] ?? null, $articles, $counts);
        $shipping = $this->map($data['shipping'] ?? null);
        $method = in_array($shipping['method'] ?? null, WebOrder::SHIPPING_METHODS, true) ? (string) $shipping['method'] : 'eigen';
        $shippingExcl = $this->cents($shipping['priceExcl'] ?? null);
        $shippingVat = max(0, $this->cents($shipping['price'] ?? null) - $shippingExcl);

        $totals = $this->map($data['totals'] ?? null);
        $lineIncl = array_sum(array_column($lines, 'line_incl_cents'));
        $totalIncl = is_numeric($totals['total'] ?? null) ? $this->cents($totals['total']) : $lineIncl + $shippingExcl + $shippingVat;
        $exclFromRates = 0;
        $hasRates = false;
        foreach (is_array($totals['byRate'] ?? null) ? $totals['byRate'] : [] as $rate) {
            if (is_array($rate) && is_numeric($rate['excl'] ?? null)) {
                $exclFromRates += $this->cents($rate['excl']);
                $hasRates = true;
            }
        }
        $totalIncl = max(0, $totalIncl);
        $excl = $hasRates ? $exclFromRates : array_sum(array_column($lines, 'line_excl_cents')) + $shippingExcl;
        $excl = max(0, min($excl, $totalIncl));

        $online = ($data['payment'] ?? '') === 'online';
        $pay = $this->map($data['pay'] ?? null);
        $payStatus = null;
        if ($online) {
            $payStatus = in_array($pay['status'] ?? null, [WebOrder::PAY_OPEN, WebOrder::PAY_PAID, WebOrder::PAY_FAILED, WebOrder::PAY_EXPIRED], true) ? (string) $pay['status'] : WebOrder::PAY_OPEN;
        }
        $status = self::STATUS_MAP[$this->str(($row['status'] ?? null))] ?? WebOrder::NEW;
        $cancelledAt = null;
        if ($status === WebOrder::CANCELLED) {
            $cancelledAt = $updatedAt;
            foreach (is_array($data['history'] ?? null) ? $data['history'] : [] as $entry) {
                if (is_array($entry) && ($entry['status'] ?? null) === 'geannuleerd' && is_string($entry['at'] ?? null)) {
                    $cancelledAt = $this->moment($entry['at']) ?? $cancelledAt;
                }
            }
        }

        $guest = $this->map($data['guest'] ?? null);
        $hash = is_string($guest['hash'] ?? null) && preg_match('/^[0-9a-f]{64}$/', $guest['hash']) === 1 ? $guest['hash'] : null;
        if ($hash !== null && ($customerId !== null || isset($hashes[$hash]))) {
            $hash = null;
            $counts['guest_links_dropped']++;
        }
        if ($hash !== null) {
            $hashes[$hash] = 1;
        }

        $address = $this->address($data['address'] ?? null, $name, $company);
        $billing = is_array($data['billingAddress'] ?? null) ? $this->address($data['billingAddress'], $name, $company) : null;
        $note = $this->text($data['note'] ?? null, 1000);

        $order = new WebOrder;
        $order->timestamps = false;
        $order->forceFill([
            'id' => $this->str(($row['id'] ?? null)),
            'number' => mb_substr($this->str(($row['number'] ?? null)), 0, 20),
            'customer_id' => $customerId,
            'customer_group' => $business ? 'zakelijk' : 'particulier',
            'wholesale' => false,
            'status' => $status,
            'payment_method' => $online ? WebOrder::ONLINE : WebOrder::ON_ACCOUNT,
            'pay_status' => $payStatus,
            'name' => $name,
            'email' => $email,
            'phone' => $this->text($contact['phone'] ?? null, 40),
            'address' => $address,
            'billing_address' => $billing,
            'shipping_method' => $method,
            'shipping_excl_cents' => $shippingExcl,
            'shipping_vat_cents' => $shippingVat,
            'prices_excl' => $business,
            'excl_cents' => $excl,
            'vat_cents' => $totalIncl - $excl,
            'total_incl_cents' => $totalIncl,
            'note' => $note,
            'eta' => $this->eta($shipping['eta'] ?? null),
            'guest_token_hash' => $hash,
            'paid_at' => $payStatus === WebOrder::PAY_PAID ? ($this->moment($pay['paidAt'] ?? null) ?? $updatedAt) : null,
            'cancelled_at' => $cancelledAt,
            'archived_at' => $this->moment($row['archived_at'] ?? null),
            'created_at' => $createdAt,
            'updated_at' => $updatedAt,
        ])->save();
        $counts['orders_created']++;

        foreach ($lines as $position => $line) {
            $record = new WebOrderLine;
            $record->timestamps = false;
            $record->forceFill([...$line, 'web_order_id' => $order->id, 'position' => $position + 1, 'created_at' => $createdAt, 'updated_at' => $createdAt])->save();
            $counts['lines']++;
            if ($line['article_id'] === null) {
                $counts['lines_unlinked']++;
            }
        }

        if ($online) {
            $this->payments($order, $pay, $payStatus, $totalIncl, $createdAt, $counts);
        }
    }

    /**
     * One payment attempt per provider id of the old order; the last one carries the outcome, the earlier ones are
     * attempts that did not lead to payment. None keeps a checkout address: nothing is running here.
     *
     * @param  array<string, mixed>  $pay
     * @param  array<string, int>  $counts
     */
    private function payments(WebOrder $order, array $pay, ?string $payStatus, int $totalIncl, CarbonImmutable $createdAt, array &$counts): void
    {
        $ids = [];
        foreach ([...(is_array($pay['ids'] ?? null) ? $pay['ids'] : []), $pay['id'] ?? null] as $candidate) {
            if (is_string($candidate) && preg_match('/^[A-Za-z0-9_]{1,40}$/', $candidate) === 1 && ! in_array($candidate, $ids, true)) {
                $ids[] = $candidate;
            } elseif ($candidate !== null && $candidate !== '') {
                $counts['payments_dropped']++;
            }
        }
        if ($ids === []) {
            // An online order without a usable provider id (also when the id was dropped above): it keeps its pay status
            // but has no payment to refund or sync; reported so the owner can check these by hand.
            $counts['payments_missing']++;
        }
        $taken = [];
        foreach (WebOrderPayment::query()->whereIn('provider_id', $ids)->pluck('provider_id') as $providerId) {
            $taken[$this->str($providerId)] = true;
        }
        $last = count($ids) - 1;
        foreach ($ids as $index => $providerId) {
            if (isset($taken[$providerId])) {
                $counts['payments_dropped']++;

                continue;
            }
            $record = new WebOrderPayment;
            $record->timestamps = false;
            $record->forceFill([
                'web_order_id' => $order->id,
                'provider_id' => $providerId,
                'status' => $index === $last ? self::PROVIDER_STATUS[$payStatus ?? WebOrder::PAY_OPEN] : 'expired',
                'amount_cents' => $totalIncl,
                'checkout_url' => null,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ])->save();
            $counts['payments']++;
        }
    }

    /**
     * The lines as rows of `web_order_lines`. A line without a usable quantity is left out (and counted). A fractional
     * quantity (a quote line in metres or hours) becomes quantity 1 with the line total, so the amount stays right.
     *
     * @param  array<string, array{id: string}>  $articles
     * @param  array<string, int>  $counts
     * @return list<array<string, mixed>>
     */
    private function lines(mixed $raw, array $articles, array &$counts): array
    {
        $lines = [];
        foreach (is_array($raw) ? $raw : [] as $line) {
            $line = $this->map($line);
            $qty = is_numeric($line['qty'] ?? null) ? (float) $line['qty'] : 0.0;
            if ($qty <= 0) {
                $counts['lines_dropped']++;

                continue;
            }
            $rate = max(0, min(100, (int) round(is_numeric($line['vatRate'] ?? null) ? (float) $line['vatRate'] : 21)));
            $lineIncl = $this->cents($line['lineTotal'] ?? null);
            if (! is_numeric($line['lineTotal'] ?? null)) {
                $lineIncl = $this->cents($line['unitIncl'] ?? null) * (int) round($qty);
            }
            $lineExcl = is_numeric($line['lineExcl'] ?? null) ? $this->cents($line['lineExcl']) : $lineIncl - Money::vatInside($lineIncl, $rate);
            $name = $this->text($line['name'] ?? null, 200) ?? $this->text($line['code'] ?? null, 200) ?? 'Artikel';
            $unit = $this->text($line['unit'] ?? null, 20) ?? 'st';
            $whole = abs($qty - round($qty)) < 0.0005 ? (int) round($qty) : 0;
            if ($whole >= 1) {
                $quantity = $whole;
                $unitExcl = is_numeric($line['unitExcl'] ?? null) ? $this->cents($line['unitExcl']) : intdiv($lineExcl, $quantity);
                $unitIncl = is_numeric($line['unitIncl'] ?? null) ? $this->cents($line['unitIncl']) : intdiv($lineIncl, $quantity);
            } else {
                $counts['lines_fractional']++;
                $quantity = 1;
                $unitExcl = $lineExcl;
                $unitIncl = $lineIncl;
                $name = mb_substr($name, 0, 170).' ('.rtrim(rtrim(number_format($qty, 3, ',', ''), '0'), ',').' '.$unit.')';
            }
            $code = mb_substr($this->text($line['code'] ?? null, 60) ?? '', 0, 60);
            $baseCode = $this->text($line['baseCode'] ?? null, 60) ?? (explode('@', $code)[0]);
            $article = $articles['id:'.$this->str($line['itemId'] ?? '')] ?? $articles['code:'.mb_strtoupper($baseCode)] ?? null;
            $lines[] = [
                'article_id' => $article['id'] ?? null,
                'code' => $code,
                'base_code' => mb_substr($baseCode, 0, 60),
                'name' => mb_substr($name, 0, 200),
                'unit' => $unit,
                'qty' => $quantity,
                'stock_per' => is_numeric($line['stockPer'] ?? null) ? max(1, (int) $line['stockPer']) : 1,
                'vat_rate' => $rate,
                'unit_excl_cents' => $unitExcl,
                'unit_incl_cents' => $unitIncl,
                'line_excl_cents' => $lineExcl,
                'line_incl_cents' => $lineIncl,
            ];
        }

        return $lines;
    }

    /**
     * Finds the articles of a chunk: by the old item id (kept by the article import), else by code or old number.
     *
     * @param  array<string, array{0: array<string, mixed>, 1: array<string, mixed>}>  $decoded
     * @return array<string, array{id: string}>
     */
    private function resolveArticles(array $decoded): array
    {
        $ids = [];
        $codes = [];
        foreach ($decoded as [, $data]) {
            foreach (is_array($data['lines'] ?? null) ? $data['lines'] : [] as $line) {
                $line = $this->map($line);
                $itemId = $this->str($line['itemId'] ?? '');
                if (Str::isUuid($itemId)) {
                    $ids[] = $itemId;
                }
                $code = $this->str($line['baseCode'] ?? '') ?: explode('@', $this->str($line['code'] ?? ''))[0];
                if ($code !== '') {
                    $codes[] = $code;
                }
            }
        }
        $found = [];
        foreach ($this->articles->byIds($ids) as $id => $article) {
            if (! $article['is_group']) {
                $found['id:'.$id] = $article;
            }
        }
        foreach ($this->articles->byCodes($codes) as $code => $article) {
            if (! $article['is_group']) {
                $found['code:'.$code] = $article;
            }
        }

        return $found;
    }

    /**
     * A later run links lines that had no article yet (the article import ran after the order import), by code.
     * Only lines of orders of the old app, and only an article that is not a group.
     *
     * @param  list<string>  $orderIds
     * @param  array<string, int>  $counts
     */
    private function relinkArticles(array $orderIds, array &$counts): void
    {
        foreach (array_chunk($orderIds, 500) as $chunk) {
            $lines = WebOrderLine::query()->select(['id', 'base_code'])->whereIn('web_order_id', $chunk)->whereNull('article_id')->get();
            if ($lines->isEmpty()) {
                continue;
            }
            $found = $this->articles->byCodes(array_values(array_map(fn ($code): string => $this->str($code), $lines->pluck('base_code')->all())));
            foreach ($lines as $line) {
                $article = $found[mb_strtoupper($line->base_code)] ?? null;
                if ($article !== null && ! $article['is_group']) {
                    WebOrderLine::query()->whereKey($line->id)->update(['article_id' => $article['id']]);
                    $counts['lines_unlinked'] = max(0, $counts['lines_unlinked'] - 1);
                }
            }
        }
    }

    /**
     * The delivery address as the new orders have it: the old one had no name and no separate house number.
     *
     * @return array{name: string, company: string|null, street: string, house_number: string, postcode: string, city: string, country: string}
     */
    private function address(mixed $raw, string $name, ?string $company): array
    {
        $raw = $this->map($raw);
        $street = $this->text($raw['street'] ?? null, 160) ?? '';
        $number = '';
        if (preg_match('/^(.*?\D)[\s,]+(\d+\s?[A-Za-z0-9\-\/]{0,6})$/u', $street, $match) === 1) {
            $street = trim($match[1]);
            $number = trim($match[2]);
        }
        $country = mb_strtoupper($this->text($raw['country'] ?? null, 2) ?? '');

        return [
            'name' => $name,
            'company' => $company,
            'street' => $street,
            'house_number' => $number,
            'postcode' => $this->text($raw['postcode'] ?? null, 12) ?? '',
            'city' => $this->text($raw['city'] ?? null, 80) ?? '',
            'country' => $country === '' ? 'NL' : $country,
        ];
    }

    /**
     * The `data` column as an object; null when it is not valid JSON or not an object.
     *
     * @return array<string, mixed>|null
     */
    private function data(mixed $raw): ?array
    {
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
        $object = $this->map($decoded);

        return $object === [] ? null : $object;
    }

    /**
     * The delivery time snapshot of an old order (data.shipping.eta) in the shape of web_orders.eta, or null.
     *
     * @return array{text: string, min: int|null, max: int|null, day_type: string|null}|null
     */
    private function eta(mixed $value): ?array
    {
        $eta = $this->map($value);
        $text = $this->text($eta['text'] ?? null, 40);
        if ($text === null) {
            return null;
        }
        $days = static fn (mixed $number): ?int => is_numeric($number) && $number >= 0 ? (int) $number : null;
        $min = $days($eta['min'] ?? null);
        $max = $days($eta['max'] ?? null);
        $known = $min !== null && $max !== null && $max >= $min;
        $type = $eta['dayType'] ?? null;

        return ['text' => $text, 'min' => $known ? $min : null, 'max' => $known ? $max : null, 'day_type' => in_array($type, ['calendar', 'working'], true) ? $type : null];
    }

    /**
     * A JSON value that should be an object as an array; anything else is empty.
     *
     * @return array<string, mixed>
     */
    private function map(mixed $value): array
    {
        $object = [];
        if (is_array($value) && ! array_is_list($value)) {
            foreach ($value as $key => $item) {
                $object[(string) $key] = $item;
            }
        }

        return $object;
    }

    /** Euros (number or numeric text) to whole cents, half a cent away from zero; anything else is 0. */
    private function cents(mixed $euros): int
    {
        return is_numeric($euros) ? (int) round((float) $euros * 100) : 0;
    }

    /** Trimmed text cut to the column length; empty becomes null. */
    private function text(mixed $value, int $length): ?string
    {
        $text = trim(mb_substr(str_replace("\r", '', is_scalar($value) ? (string) $value : ''), 0, $length));

        return $text === '' ? null : $text;
    }

    private function moment(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    private function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
