<?php

namespace App\Domains\Invoices\Visma;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Klanten\Debtor;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Sends final invoices to Visma (ADR 0051): the debtor first becomes a customer (customer number = debtor number;
 * an existing number is only linked when the name matches), then the invoice a customer invoice. One round per
 * organisation at a time (cache lock), so a second click or the timer never puts an invoice in Visma twice.
 * Only invoices from `since`; parts that are off and a pause are respected at every step.
 *
 * @phpstan-import-type VismaChoices from VismaSettings
 */
final class VismaSync
{
    private const int BATCH = 50;

    public function __construct(
        private readonly VismaClient $client,
        private readonly VismaSettings $settings,
        private readonly InvoiceSettings $invoicing,
        private readonly VismaLogbook $log,
        private readonly Tenancy $tenancy,
    ) {}

    /**
     * One invoice, by hand.
     *
     * @param  array{source?: string, actor?: string}  $origin
     */
    public function pushOne(Invoice $invoice, array $origin): VismaInvoice
    {
        return $this->locked(fn (): VismaInvoice => $this->push($invoice->id, $origin));
    }

    /**
     * All final invoices that still have to go, oldest first, at most one batch.
     *
     * @param  array{source?: string, actor?: string}  $origin
     * @return array{sent: int, failed: int, errors: list<string>, skipped: string|null}
     */
    public function sync(array $origin): array
    {
        if (! $this->settings->connected()) {
            return ['sent' => 0, 'failed' => 0, 'errors' => [], 'skipped' => 'not_connected'];
        }
        if ($this->settings->get()['paused']) {
            return ['sent' => 0, 'failed' => 0, 'errors' => [], 'skipped' => 'paused'];
        }

        return $this->locked(function () use ($origin): array {
            $ids = $this->pending()->select(['id'])->orderBy('finalized_at')->orderBy('number')->limit(self::BATCH)->get()->map(static fn (Invoice $invoice): string => $invoice->id);
            $out = ['sent' => 0, 'failed' => 0, 'errors' => [], 'skipped' => null];
            foreach ($ids as $id) {
                try {
                    $this->push($id, $origin);
                    $out['sent']++;
                } catch (VismaError $error) {
                    $out['failed']++;
                    if (count($out['errors']) < 5) {
                        $out['errors'][] = $error->getMessage();
                    }
                    if (in_array($error->reason, VismaError::STOP_CODES, true) || in_array($error->reason, VismaError::CONTROL_CODES, true)) {
                        break;
                    }
                }
            }

            return $out;
        });
    }

    /**
     * Final invoices that still have to go to Visma, with the filters of the settings: from `since`, only the kinds
     * whose part is on, and without creating customers only invoices of debtors that are linked already (the rest
     * would fail every round and block later invoices).
     *
     * @return Builder<Invoice>
     */
    public function pending(): Builder
    {
        $choices = $this->settings->get();
        $query = Invoice::query()->where('status', '<>', Invoice::DRAFT)
            ->whereNotExists(fn (QueryBuilder $sent) => $sent->selectRaw('1')->from('visma_invoices')->whereColumn('visma_invoices.invoice_id', 'invoices.id')
                ->where('visma_invoices.tenant_id', $this->tenancy->id())->whereNotNull('visma_invoices.visma_invoice_id'));
        if ($choices['since'] !== '') {
            $query->where('invoice_date', '>=', $choices['since']);
        }
        if (! $choices['parts']['credits']) {
            $query->where('kind', '<>', Invoice::CREDIT);
        }
        if (! $choices['parts']['invoices']) {
            $query->where('kind', Invoice::CREDIT);
        }
        if (! $choices['parts']['customers']) {
            $query->whereIn('debtor_id', VismaCustomer::query()->select('debtor_id'));
        }

        return $query;
    }

    /**
     * Saves another app registration with what a change of environment brings, all or nothing and never during a round.
     * Back to sandbox is refused once the real administration has invoices or customers of us: the way back to production
     * lets go of all links, and then everything would be sent to the real books a second time. Says whether links went.
     *
     * @param  callable(): void  $save
     */
    public function changeApp(string $from, string $to, callable $save): bool
    {
        if ($from === $to) {
            $save();

            return false;
        }

        return $this->locked(fn (): bool => DB::transaction(function () use ($from, $save): bool {
            if ($from === 'production' && (VismaInvoice::query()->whereNotNull('visma_invoice_id')->exists() || VismaCustomer::query()->exists())) {
                throw new VismaError('production_in_use', 'Er staan al facturen of klanten in de echte administratie. Terug naar de testomgeving kan niet meer, want daarna zouden ze dubbel in Visma komen.', 409);
            }
            $save();

            return $from === 'sandbox' && $this->forgetSandbox();
        }));
    }

    /**
     * Lets go of the test administration: production does not know its invoices, customers, articles and terms, so what
     * was sent to it would count as sent for ever and never reach the real books. Says whether there was anything.
     */
    private function forgetSandbox(): bool
    {
        $choices = $this->settings->get();
        $links = VismaInvoice::query()->exists() || VismaCustomer::query()->exists();
        VismaInvoice::query()->delete();
        VismaCustomer::query()->delete();
        $this->settings->save(['articles' => [], 'terms_of_payment_id' => '']);

        return $links || $choices['articles'] !== [] || $choices['terms_of_payment_id'] !== '';
    }

    /**
     * The state for Beheer > Visma.
     *
     * @return array{configured: bool, environment: string, connected: bool, settings: VismaChoices, pending: int, held: int, failed: int}
     */
    public function status(): array
    {
        $choices = $this->settings->get();
        $pending = $this->pending()->count();
        $failed = $this->pending()->whereExists(fn (QueryBuilder $error) => $error->selectRaw('1')->from('visma_invoices')->whereColumn('visma_invoices.invoice_id', 'invoices.id')
            ->where('visma_invoices.tenant_id', $this->tenancy->id())->whereNotNull('visma_invoices.error'))->count();
        $held = 0;
        if (in_array(false, $choices['parts'], true)) {
            $all = Invoice::query()->where('status', '<>', Invoice::DRAFT)
                ->whereNotExists(fn (QueryBuilder $sent) => $sent->selectRaw('1')->from('visma_invoices')->whereColumn('visma_invoices.invoice_id', 'invoices.id')
                    ->where('visma_invoices.tenant_id', $this->tenancy->id())->whereNotNull('visma_invoices.visma_invoice_id'));
            if ($choices['since'] !== '') {
                $all->where('invoice_date', '>=', $choices['since']);
            }
            $held = max(0, $all->count() - $pending);
        }

        return [
            'configured' => $this->settings->configured(),
            'environment' => $this->settings->app()['environment'],
            'connected' => $this->settings->connected(),
            'settings' => $choices,
            'pending' => $pending,
            'held' => $held,
            'failed' => $failed,
        ];
    }

    /**
     * Articles and payment terms of Visma, to choose from.
     *
     * @param  array{source?: string, actor?: string}  $origin
     * @return array{articles: list<array{id: string, number: string, name: string}>, terms: list<array{id: string, name: string, days: int}>}
     */
    public function options(array $origin): array
    {
        try {
            $articles = $this->client->list('/articles');
            $terms = $this->client->list('/termsofpayments');
        } catch (VismaError $error) {
            $this->log->record('opties', false, $error->getMessage(), 'van', '', $origin);
            throw $error;
        }
        $this->log->record('opties', true, count($articles).' artikelen en '.count($terms).' betalingstermijnen opgehaald', 'van', '', $origin);
        $text = static fn (mixed $value, int $length): string => is_scalar($value) ? mb_substr(trim((string) $value), 0, $length) : '';

        return [
            'articles' => array_values(array_map(static fn (array $article): array => [
                'id' => VismaSettings::guid($article['Id'] ?? null), 'number' => $text($article['Number'] ?? null, 40), 'name' => $text($article['Name'] ?? null, 120),
            ], array_filter($articles, static fn (array $article): bool => ($article['IsActive'] ?? true) !== false && VismaSettings::guid($article['Id'] ?? null) !== ''))),
            'terms' => array_values(array_map(static fn (array $term): array => [
                'id' => VismaSettings::guid($term['Id'] ?? null), 'name' => $text($term['Name'] ?? null, 120), 'days' => is_numeric($term['NumberOfDays'] ?? null) ? (int) $term['NumberOfDays'] : 0,
            ], array_filter($terms, static fn (array $term): bool => VismaSettings::guid($term['Id'] ?? null) !== ''))),
        ];
    }

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function locked(callable $work): mixed
    {
        try {
            return Cache::lock('visma-run:'.$this->tenancy->id(), 600)->block(30, $work);
        } catch (LockTimeoutException) {
            throw new VismaError('busy', 'Er loopt al een ronde naar Visma. Probeer het zo opnieuw.', 409);
        }
    }

    /**
     * @param  array{source?: string, actor?: string}  $origin
     */
    private function push(string $invoiceId, array $origin): VismaInvoice
    {
        $invoice = Invoice::query()->select(Invoice::COLUMNS)->with('lines')
            ->whereKey($invoiceId)->first() ?? throw new VismaError('not_found', 'Factuur niet gevonden.', 404);
        if ($invoice->isDraft()) {
            throw new VismaError('not_final', 'Maak de factuur eerst definitief.', 409);
        }
        $record = VismaInvoice::query()->select(VismaInvoice::COLUMNS)->firstOrNew(['invoice_id' => $invoice->id]);
        if ($record->visma_invoice_id === '') {
            throw new VismaError('no_id', 'Visma gaf eerder geen factuur-id terug; controleer in Visma of de factuur er staat. Hij wordt niet opnieuw verstuurd.', 409);
        }
        if ($record->visma_invoice_id !== null) {
            return $record;
        }
        $this->assertMayPush($invoice);
        $choices = $this->settings->get();
        $reference = (string) $invoice->number;
        try {
            $original = null;
            if ($invoice->isCredit() && $invoice->credit_of_id !== null) {
                $original = VismaInvoice::query()->where('invoice_id', $invoice->credit_of_id)->value('visma_invoice_id');
            }
            $built = VismaPayload::invoice($invoice, 'x', $choices['articles'], $this->invoicing->get()['categories'], is_string($original) && $original !== '' ? $original : null);
            if (isset($built['missing'])) {
                throw new VismaError('no_article', 'Kies in Beheer > Visma een artikel voor: '.implode(', ', $built['missing']).'.', 409);
            }
            $customerId = $this->customer($invoice, $choices, $origin);
            // Pausing or switching a part off while the customer was made counts for this invoice too.
            $this->assertMayPush($invoice);
            $out = $this->client->api('POST', '/customerinvoices', [...($built['body'] ?? []), 'CustomerId' => $customerId]);
            $id = $out['Id'] ?? null;
            $number = $out['InvoiceNumber'] ?? null;
            if (! is_scalar($id) || (string) $id === '') {
                // The invoice may well exist in Visma: never post it again blindly. An empty id keeps it out of the
                // pending list; the error and the logbook ask the beheerder to check Visma.
                $record->forceFill(['visma_invoice_id' => '', 'synced_at' => CarbonImmutable::now()])->save();
                throw new VismaError('no_id', 'Visma gaf geen factuur-id terug; controleer in Visma of de factuur er staat. Hij wordt niet opnieuw verstuurd.');
            }
            $record->forceFill([
                'visma_invoice_id' => mb_substr((string) $id, 0, 64),
                'visma_number' => is_scalar($number) ? mb_substr((string) $number, 0, 40) : null,
                'synced_at' => CarbonImmutable::now(),
                'error' => null,
            ])->save();
            $this->log->record('factuur', true, ($invoice->isCredit() ? 'Creditfactuur' : 'Verkoopfactuur').' aangemaakt in Visma'.($record->visma_number !== null ? ' (nummer '.$record->visma_number.')' : ''), 'naar', $reference, $origin);
        } catch (VismaError $error) {
            if (! in_array($error->reason, VismaError::CONTROL_CODES, true)) {
                $record->forceFill(['error' => mb_substr($error->getMessage(), 0, 300)])->save();
                $this->log->record('factuur', false, $error->getMessage(), 'naar', $reference, $origin);
            }
            throw $error;
        }

        return $record;
    }

    private function assertMayPush(Invoice $invoice): void
    {
        $current = $this->settings->get();
        $part = $invoice->isCredit() ? 'credits' : 'invoices';
        if ($current['paused']) {
            throw new VismaError('paused', 'De koppeling staat op pauze: hervat hem eerst.', 409);
        }
        if (! $current['parts'][$part]) {
            throw new VismaError('part_off', VismaSettings::PARTS[$part].' staat uit.', 409);
        }
    }

    /**
     * The Visma customer of the debtor of the invoice; made or linked on the first invoice.
     *
     * @param  array{terms_of_payment_id: string, parts: array{customers: bool}}  $choices
     * @param  array{source?: string, actor?: string}  $origin
     */
    private function customer(Invoice $invoice, array $choices, array $origin): string
    {
        if ($invoice->debtor_id === null) {
            throw new VismaError('no_debtor', 'De factuur heeft geen debiteur.', 409);
        }
        $linked = VismaCustomer::query()->where('debtor_id', $invoice->debtor_id)->value('visma_customer_id');
        if (is_string($linked)) {
            return $linked;
        }
        $debtor = Debtor::query()->select(Debtor::COLUMNS)->find($invoice->debtor_id) ?? throw new VismaError('no_debtor', 'De factuur heeft geen debiteur.', 409);
        if ($choices['terms_of_payment_id'] === '') {
            throw new VismaError('no_terms', 'Kies in Beheer > Visma een betalingstermijn voor nieuwe klanten.', 409);
        }
        $reference = 'Debiteur '.$debtor->number;
        $found = VismaClient::items($this->client->api('GET', '/customers?$filter='.rawurlencode("CustomerNumber eq '".$debtor->number."'")))[0] ?? null;
        if ($found !== null) {
            $name = is_string($found['Name'] ?? null) ? trim($found['Name']) : '';
            if (mb_strtolower($name) !== mb_strtolower(trim($debtor->name))) {
                throw new VismaError('number_taken', 'Klantnummer '.$debtor->number.' bestaat in Visma al voor "'.mb_substr($name, 0, 80).'". Verhoog het eerste debiteurnummer.', 409);
            }
            $id = $found['Id'] ?? null;
            $this->log->record('klant', true, 'Gekoppeld aan de bestaande klant in Visma', 'naar', $reference, $origin);
        } else {
            if (! $choices['parts']['customers']) {
                throw new VismaError('customers_off', 'Klanten aanmaken in Visma staat uit en debiteur '.$debtor->number.' staat er nog niet in.', 409);
            }
            $id = $this->client->api('POST', '/customers', VismaPayload::customer($debtor, $choices['terms_of_payment_id']))['Id'] ?? null;
            $this->log->record('klant', true, 'Klant aangemaakt in Visma', 'naar', $reference, $origin);
        }
        if (! is_scalar($id) || (string) $id === '') {
            throw new VismaError('api_error', 'Visma gaf geen klant-id terug.');
        }
        VismaCustomer::query()->create(['debtor_id' => $debtor->id, 'visma_customer_id' => mb_substr((string) $id, 0, 64)]);

        return (string) $id;
    }
}
