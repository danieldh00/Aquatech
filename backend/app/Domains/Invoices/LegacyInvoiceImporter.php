<?php

namespace App\Domains\Invoices;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\Debtor;
use App\Support\Legacy\LegacyLinks;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Copies the invoices of the old app (schema of the old hub) into this database (ADR 0050). The ids stay the same; a
 * customer or debtor is linked when it was imported before (klanten:import-oud). A final invoice keeps its number and
 * its stored totals: it is never recalculated (ADR 0009). Amounts of the old app (euros with decimals) become cents.
 *
 * Safe to run again: an invoice that is already here (same id) is left alone. A link to a work order, quote or web
 * order that is not here yet stays empty; the importer of that order fills it (LegacyLinks::restore, Melding: TAK-0199).
 */
final class LegacyInvoiceImporter
{
    public function __construct(private readonly Tenancy $tenancy) {}

    private const string NUMBER = '/^(.*?)(\d{4})-(\d+)$/';

    /**
     * @return array<string, int>
     */
    public function run(ConnectionInterface $legacy, string $schema, bool $dryRun = false): array
    {
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $schema) !== 1) {
            throw new InvalidArgumentException('The schema name is not a plain identifier.');
        }
        $counts = ['invoices_created' => 0, 'invoices_existing' => 0, 'lines_created' => 0, 'customer_links_dropped' => 0, 'debtor_links_dropped' => 0, 'totals_kept_old' => 0];

        DB::beginTransaction();
        try {
            $tenant = $legacy->table($schema.'.tenants')->whereNull('parent_id')->where('environment', 'live')->orderBy('created_at')->value('id');
            if (! is_string($tenant)) {
                throw new RuntimeException('No main organisation found in the old database.');
            }
            $existing = Invoice::query()->pluck('id')->flip()->all();
            $customers = Customer::query()->pluck('id')->flip()->all();
            $debtors = Debtor::query()->pluck('id')->flip()->all();
            $tenantId = $this->tenancy->id();
            $parents = [
                'work_orders' => LegacyLinks::existing('work_orders', $tenantId),
                'quotes' => LegacyLinks::existing('quotes', $tenantId),
                'web_orders' => LegacyLinks::existing('web_orders', $tenantId),
            ];
            $credits = [];

            $rows = $legacy->table($schema.'.invoices')->where('tenant_id', $tenant)
                ->select(['id', 'number', 'status', 'kind', 'credit_of', 'customer_id', 'customer_name', 'work_order_id', 'quote_id', 'invoice_date', 'due_date',
                    'subtotal', 'vat_total', 'total', 'data', 'stock_booked', 'finalized_at', 'paid_at', 'credited_at', 'exported_at', 'debtor_id',
                    'shop_order_id', 'sent_at', 'sent_to', 'send_error', 'archived_at', 'created_at', 'updated_at'])
                ->orderBy('created_at')->get();
            foreach ($rows as $row) {
                $id = self::str($row->id);
                if (isset($existing[$id])) {
                    $counts['invoices_existing']++;

                    continue;
                }
                $this->importOne($row, $customers, $debtors, $parents, $counts);
                if (is_string($row->credit_of) && $row->credit_of !== '') {
                    $credits[$id] = $row->credit_of;
                }
                $counts['invoices_created']++;
            }
            foreach ($credits as $id => $original) {
                if (Invoice::query()->whereKey($original)->exists()) {
                    Invoice::query()->whereKey($id)->update(['credit_of_id' => $original]);
                }
            }
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        return $counts;
    }

    /**
     * @param  array<array-key, int>  $customers
     * @param  array<array-key, int>  $debtors
     * @param  array{work_orders: array<string, true>, quotes: array<string, true>, web_orders: array<string, true>}  $parents
     * @param  array<string, int>  $counts
     */
    private function importOne(\stdClass $row, array $customers, array $debtors, array $parents, array &$counts): void
    {
        $data = json_decode(is_string($row->data ?? null) ? $row->data : '{}', true);
        $data = is_array($data) ? $data : [];
        $customer = is_array($data['customer'] ?? null) ? $data['customer'] : [];
        $status = in_array($row->status ?? '', ['concept', 'definitief', 'betaald'], true) ? (string) $row->status : 'concept';
        $number = $status === 'concept' ? null : (is_string($row->number ?? null) ? $row->number : null);
        if ($number === null) {
            $status = 'concept';
        }
        preg_match(self::NUMBER, (string) $number, $parts);

        $lines = [];
        foreach (is_array($data['lines'] ?? null) ? $data['lines'] : [] as $line) {
            if (! is_array($line)) {
                continue;
            }
            $vat = (int) self::num($line['vat'] ?? 21);
            $lines[] = [
                'code' => self::text($line['code'] ?? null, 40),
                'description' => (string) self::text($line['description'] ?? '', 500) ?: '-',
                'quantity_hundredths' => (int) round(self::num($line['qty'] ?? 0) * 100),
                'unit' => self::text($line['unit'] ?? null, 12),
                'unit_price_cents' => (int) round(self::num($line['price'] ?? 0) * 100),
                'vat_rate' => in_array($vat, InvoiceMath::VAT_RATES, true) ? $vat : 21,
                'revenue_group' => array_key_exists(self::str($line['group'] ?? ''), InvoiceMath::GROUPS) ? self::str($line['group']) : 'producten',
                'is_deposit' => ($line['deposit'] ?? false) === true,
            ];
        }
        $discountType = ($data['discountType'] ?? 'pct') === 'amount' ? 'amount' : 'pct';
        $discountBp = $discountType === 'pct' ? (int) round(self::num($data['discountPct'] ?? 0) * 100) : 0;
        $discountCents = $discountType === 'amount' ? (int) round(self::num($data['discountAmount'] ?? 0) * 100) : 0;
        $totals = InvoiceMath::totals($lines, false, $discountType, max(0, min(10000, $discountBp)), max(0, $discountCents));
        $oldTotal = (int) round(self::num($row->total ?? 0) * 100);
        $oldExcl = (int) round(self::num($row->subtotal ?? 0) * 100);
        $oldVat = (int) round(self::num($row->vat_total ?? 0) * 100);
        if ($status !== 'concept' && $oldTotal !== $totals['total_cents']) {
            $counts['totals_kept_old']++;
        }
        $customerId = is_string($row->customer_id ?? null) && isset($customers[$row->customer_id]) ? $row->customer_id : null;
        if ($customerId === null && is_string($row->customer_id ?? null)) {
            $counts['customer_links_dropped']++;
        }
        $debtorId = is_string($row->debtor_id ?? null) && isset($debtors[$row->debtor_id]) ? $row->debtor_id : null;
        if ($debtorId === null && is_string($row->debtor_id ?? null)) {
            $counts['debtor_links_dropped']++;
        }
        $shopOrder = self::str($row->shop_order_id ?? '');
        $webOrderId = preg_match('/^web:([0-9a-f-]{36})$/i', $shopOrder, $match) === 1 ? $match[1] : null;
        $invoiceDate = self::date($row->invoice_date ?? null) ?? CarbonImmutable::now('Europe/Amsterdam');
        $deposit = is_array($data['deposit'] ?? null) ? ['quote_number' => self::str($data['deposit']['quoteNumber'] ?? ''), 'amount_cents' => (int) round(self::num($data['deposit']['amount'] ?? 0) * 100)] : null;

        $invoice = new Invoice;
        $invoice->forceFill([
            'id' => self::str($row->id),
            'number' => $number,
            'number_prefix' => $number === null ? null : ($parts[1] ?? ''),
            'number_year' => $number === null || ! isset($parts[2]) ? null : (int) $parts[2],
            'number_sequence' => $number === null || ! isset($parts[3]) ? null : (int) $parts[3],
            'status' => $status,
            'kind' => ($row->kind ?? '') === 'credit' ? Invoice::CREDIT : Invoice::INVOICE,
            'customer_id' => $customerId,
            'debtor_id' => $debtorId,
            'web_order_id' => LegacyLinks::keep(strtolower($webOrderId ?? ''), $parents['web_orders']),
            'quote_id' => LegacyLinks::keep(strtolower(self::uuid($row->quote_id ?? null) ?? ''), $parents['quotes']),
            'work_order_id' => LegacyLinks::keep(strtolower(self::uuid($row->work_order_id ?? null) ?? ''), $parents['work_orders']),
            'source' => 'import',
            'invoice_date' => $invoiceDate,
            'due_date' => self::date($row->due_date ?? null) ?? $invoiceDate,
            'payment_days' => is_numeric($data['paymentDays'] ?? null) ? max(0, min(365, (int) $data['paymentDays'])) : null,
            'language' => ($data['language'] ?? 'nl') === 'en' ? 'en' : 'nl',
            'reference' => self::text($data['reference'] ?? null, 120),
            'customer' => [
                'name' => self::text($customer['name'] ?? null, 200), 'contact' => self::text($customer['contact'] ?? null, 200),
                'address' => self::text($customer['address'] ?? null, 400), 'email' => self::text($customer['email'] ?? null, 200),
                'phone' => self::text($customer['phone'] ?? null, 40), 'vat_number' => self::text($customer['vatNumber'] ?? null, 30),
            ],
            'customer_name' => (string) self::text($row->customer_name ?? '', 200),
            'intro' => self::text($data['intro'] ?? null, 2000),
            'notes' => self::text($data['notes'] ?? null, 2000),
            'discount_type' => $discountType,
            'discount_bp' => max(0, min(10000, $discountBp)),
            'discount_cents' => max(0, $discountCents),
            'discount_note' => self::text($data['discountNote'] ?? null, 120),
            'subtotal_cents' => $totals['subtotal_cents'],
            'discount_total_cents' => $totals['discount_total_cents'],
            // A final invoice keeps the totals it was sent with.
            'excl_cents' => $status === 'concept' ? $totals['excl_cents'] : $oldExcl,
            'vat_cents' => $status === 'concept' ? $totals['vat_cents'] : $oldVat,
            'total_cents' => $status === 'concept' ? $totals['total_cents'] : $oldTotal,
            'vat_breakdown' => ['vat' => $totals['vat'], 'categories' => $totals['categories']],
            'deposit' => $deposit,
            'stock_booked' => (int) self::num($row->stock_booked ?? 0) === 1,
            'paid_via' => $status === 'betaald' ? 'handmatig' : null,
            'finalized_at' => $row->finalized_at ?? null,
            'paid_at' => $row->paid_at ?? null,
            'credited_at' => $row->credited_at ?? null,
            'exported_at' => $row->exported_at ?? null,
            'sent_at' => $row->sent_at ?? null,
            'archived_at' => $row->archived_at ?? null,
            'sent_to' => self::text($row->sent_to ?? null, 254),
            'send_error' => self::text($row->send_error ?? null, 500),
            'created_at' => $row->created_at ?? CarbonImmutable::now(),
            'updated_at' => $row->updated_at ?? CarbonImmutable::now(),
        ])->save();

        foreach ($lines as $position => $line) {
            $model = new InvoiceLine;
            $model->forceFill([...$line, 'invoice_id' => $invoice->id, 'position' => $position + 1,
                'amount_cents' => InvoiceMath::lineAmount($line['quantity_hundredths'], $line['unit_price_cents'])])->save();
            $counts['lines_created']++;
        }
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function num(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}/', $value) !== 1) {
            return null;
        }
        $date = CarbonImmutable::createFromFormat('!Y-m-d', substr($value, 0, 10), 'Europe/Amsterdam');

        return $date instanceof CarbonImmutable ? $date : null;
    }

    private static function uuid(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1 ? $value : null;
    }

    private static function text(mixed $value, int $length): ?string
    {
        $text = is_string($value) ? trim(mb_substr($value, 0, $length)) : '';

        return $text === '' ? null : $text;
    }
}
