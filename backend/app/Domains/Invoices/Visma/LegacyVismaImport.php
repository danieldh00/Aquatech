<?php

namespace App\Domains\Invoices\Visma;

use App\Domains\Invoices\Invoice;
use App\Domains\Klanten\Debtor;
use App\Domains\Mail\LegacyMailImport;
use App\Support\Legacy\LegacySchema;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Takes the Visma connection of the old app over (ADR 0051), so nothing that already is in Visma goes there twice:
 * - per invoice the Visma id, number, moment and last error (old columns `invoices.visma_*`) into `visma_invoices`;
 * - per debtor the Visma customer id (`debtors.visma_customer_id`) into `visma_customers`;
 * - the choices (`visma`: articles per revenue category, payment term, automatic, since, controls) and the app
 *   registration (`vismaApp`, without the old redirect URI: the return page moved);
 * - the encrypted client secret and refresh token, decrypted with the master key of the old app (see
 *   LegacyMailImport::open) and stored encrypted with the key of this app. Secrets are never printed.
 *
 * Run it after facturen:import-oud and klanten:import-oud: a link to an invoice or debtor that is not here (yet) is
 * skipped and counted. Safe to run again: existing links are left alone.
 */
final class LegacyVismaImport
{
    public function __construct(private readonly VismaSettings $visma) {}

    /**
     * Reads the old values and, unless dry-run, stores them. A secret is `imported`, `missing`, `no_key` or
     * `unreadable`.
     *
     * @return array{invoices: int, invoices_existing: int, invoices_missing: int, customers: int, customers_existing: int, customers_missing: int, choices: bool, app: bool, client_secret: string, refresh_token: string}
     */
    public function run(LegacySchema $legacy, string $tenantId, ?string $masterKey, bool $dryRun): array
    {
        $result = ['invoices' => 0, 'invoices_existing' => 0, 'invoices_missing' => 0, 'customers' => 0, 'customers_existing' => 0, 'customers_missing' => 0,
            'choices' => false, 'app' => false, 'client_secret' => 'missing', 'refresh_token' => 'missing'];
        $counts = ['invoices' => 0, 'invoices_existing' => 0, 'invoices_missing' => 0, 'customers' => 0, 'customers_existing' => 0, 'customers_missing' => 0];

        DB::beginTransaction();
        try {
            $this->invoices($legacy, $tenantId, $counts);
            $this->customers($legacy, $tenantId, $counts);

            $old = $this->value($legacy, $tenantId, 'visma');
            if (is_array($old) && $old !== []) {
                $this->visma->save([
                    'articles' => $old['articles'] ?? [],
                    'terms_of_payment_id' => $old['termsOfPaymentId'] ?? '',
                    'auto_sync' => $old['autoSync'] ?? false,
                    'since' => $old['since'] ?? '',
                    'company_name' => $old['companyName'] ?? '',
                    'environment' => $old['environment'] ?? '',
                    'connected_at' => $old['connectedAt'] ?? '',
                    'connected_by' => $old['connectedBy'] ?? '',
                    'paused' => $old['paused'] ?? false,
                    'parts' => $old['parts'] ?? [],
                    'scopes' => $old['scopes'] ?? '',
                ]);
                $result['choices'] = true;
            }
            $app = $this->value($legacy, $tenantId, 'vismaApp');
            if (is_array($app) && is_string($app['clientId'] ?? null) && $app['clientId'] !== '') {
                $this->visma->saveApp(['client_id' => $app['clientId'], 'environment' => $app['environment'] ?? 'sandbox']);
                $result['app'] = true;
            }

            [$result['client_secret'], $secret] = $this->secret($legacy, $tenantId, 'vismaClientSecret', $masterKey);
            if ($secret !== null) {
                $this->visma->setClientSecret($secret);
            }
            [$result['refresh_token'], $token] = $this->secret($legacy, $tenantId, 'vismaRefreshToken', $masterKey);
            if ($token !== null) {
                $this->visma->setRefreshToken($token);
            }
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
        $dryRun ? DB::rollBack() : DB::commit();

        return [...$result, ...$counts];
    }

    /**
     * @param  array{invoices: int, invoices_existing: int, invoices_missing: int, customers: int, customers_existing: int, customers_missing: int}  $counts
     */
    private function invoices(LegacySchema $legacy, string $tenantId, array &$counts): void
    {
        $here = Invoice::query()->pluck('id')->flip()->all();
        $linked = VismaInvoice::query()->pluck('invoice_id')->flip()->all();
        $rows = $legacy->table('invoices')->where('tenant_id', $tenantId)
            ->where(static fn (QueryBuilder $query): QueryBuilder => $query->whereNotNull('visma_invoice_id')->orWhere('visma_error', '<>', ''))
            ->select(['id', 'visma_invoice_id', 'visma_number', 'visma_synced_at', 'visma_error'])->orderBy('id')->get();
        foreach ($rows as $row) {
            $id = is_string($row->id) ? $row->id : '';
            if (! isset($here[$id])) {
                $counts['invoices_missing']++;

                continue;
            }
            if (isset($linked[$id])) {
                $counts['invoices_existing']++;

                continue;
            }
            $vismaId = self::text($row->visma_invoice_id, 64);
            VismaInvoice::query()->create([
                'invoice_id' => $id,
                'visma_invoice_id' => $vismaId,
                'visma_number' => self::text($row->visma_number, 40),
                'synced_at' => $vismaId !== null && is_string($row->visma_synced_at) && $row->visma_synced_at !== '' ? CarbonImmutable::parse($row->visma_synced_at) : null,
                'error' => $vismaId === null ? self::text($row->visma_error, 300) : null,
            ]);
            $counts['invoices']++;
        }
    }

    /**
     * @param  array{invoices: int, invoices_existing: int, invoices_missing: int, customers: int, customers_existing: int, customers_missing: int}  $counts
     */
    private function customers(LegacySchema $legacy, string $tenantId, array &$counts): void
    {
        $here = Debtor::query()->pluck('id')->flip()->all();
        $linked = VismaCustomer::query()->pluck('debtor_id')->flip()->all();
        $rows = $legacy->table('debtors')->where('tenant_id', $tenantId)->whereNotNull('visma_customer_id')
            ->select(['id', 'visma_customer_id'])->orderBy('id')->get();
        foreach ($rows as $row) {
            $id = is_string($row->id) ? $row->id : '';
            $vismaId = self::text($row->visma_customer_id, 64);
            if ($vismaId === null || ! isset($here[$id])) {
                $counts['customers_missing']++;

                continue;
            }
            if (isset($linked[$id])) {
                $counts['customers_existing']++;

                continue;
            }
            VismaCustomer::query()->create(['debtor_id' => $id, 'visma_customer_id' => $vismaId]);
            $counts['customers']++;
        }
    }

    /**
     * An encrypted secret of the old app: its state and, when it opened, the plain value.
     *
     * @return array{0: string, 1: string|null}
     */
    private function secret(LegacySchema $legacy, string $tenantId, string $key, ?string $masterKey): array
    {
        $sealed = $this->value($legacy, $tenantId, $key);
        $text = is_array($sealed) && is_string($sealed['enc'] ?? null) && $sealed['enc'] !== '' ? $sealed['enc'] : null;
        if ($text === null) {
            return ['missing', null];
        }
        if ($masterKey === null) {
            return ['no_key', null];
        }
        $plain = LegacyMailImport::open($text, $masterKey, $tenantId.':'.$key);
        if ($plain === null || $plain === '' || strlen($plain) > 4000) {
            return ['unreadable', null];
        }

        return ['imported', $plain];
    }

    /** The decoded JSON value of a setting of the old app (column `value` is JSON text). */
    private function value(LegacySchema $legacy, string $tenantId, string $key): mixed
    {
        $raw = $legacy->table('settings')->where('tenant_id', $tenantId)->where('key', $key)->value('value');

        return is_string($raw) ? json_decode($raw, true) : null;
    }

    private static function text(mixed $value, int $length): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }
        $text = mb_substr(trim((string) $value), 0, $length);

        return $text === '' ? null : $text;
    }
}
