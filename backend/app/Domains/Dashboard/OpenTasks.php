<?php

namespace App\Domains\Dashboard;

use App\Domains\Invoices\Invoice;
use App\Domains\Quotes\QuoteStates;
use App\Domains\Settings\Modules;
use App\Domains\Stock\StockDirectory;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Refunds\PaidBack;
use App\Models\User;
use App\Support\LocalDay;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What is still to do for the signed-in user (the old /api/tasks): work orders to schedule, finished ones without a final nacalculatie, accepted quotes nothing was done with, customers who ask for a new quote, new webshop orders, refunds that did not go through or need a credit note, unsent invoices,
 * purchase proposals to approve, articles below minimum without preferred supplier and articles without a category. Every task needs the module of its own screen and
 * the right to carry it out (not only to look); only tasks with at least one open point are returned, with at most five lines each.
 */
final class OpenTasks
{
    private const int LINES = 5;

    private const int NOT_INVOICED_DAYS = 30;

    private const int REFUND_HOURS = 24;

    private const int REFUND_FAILED_DAYS = 30;

    private const int PARCEL_SILENT_DAYS = 3;

    private const int SUPPLIER_SILENT_DAYS = 5;

    public function __construct(private readonly Tenancy $tenancy, private readonly Modules $modules, private readonly StockDirectory $stock) {}

    /**
     * @return list<array{key: string, title: string, count: int, route: string, items: list<array{label: string, meta: string, route: string}>}>
     */
    public function for(User $user): array
    {
        if (! $this->modules->isOn('dashboard-taken')) {
            return [];
        }
        $tasks = [];
        if ($user->hasRight('planning.bewerken') && $this->modules->isOn('planning')) {
            $query = $this->base('work_orders')->whereNull('deleted_at')->whereNull('archived_at')->where('status', 'open');
            $tasks[] = $this->task('in-te-plannen', 'Werkorders in te plannen', $query, '/planning', ['id', 'number', 'customer_name', 'title', 'created_at'],
                static fn (object $row): array => ['label' => Cells::text($row, 'number').' · '.(Cells::text($row, 'customer_name') !== '' ? Cells::text($row, 'customer_name') : (Cells::text($row, 'title') !== '' ? Cells::text($row, 'title') : 'Werkorder')), 'meta' => 'Aangemaakt '.LocalDay::label(Cells::text($row, 'created_at')), 'route' => '/werkorders/'.Cells::text($row, 'id')]);
        }
        if ($user->hasRight('gegevens.nacalculatie') && $this->modules->isOn('werkorders') && $this->modules->isOn('nacalculatie')) {
            // Material only leaves stock with a final nacalculatie (ADR 0170), so a finished work order without one is open work.
            $query = $this->base('work_orders')->whereNull('deleted_at')->whereNull('archived_at')->where('status', 'gereed')
                ->whereNotExists(fn (Builder $costing): Builder => $costing->selectRaw('1')->from('work_order_costings as c')->whereColumn('c.work_order_id', 'work_orders.id')->where('c.tenant_id', $this->tenancy->id())->where('c.status', 'definitief'));
            $tasks[] = $this->task('nacalculatie', 'Nacalculaties definitief maken', $query, '/werkorders?status=gereed', ['id', 'number', 'customer_name', 'title'],
                static fn (object $row): array => ['label' => Cells::text($row, 'number').' · '.(Cells::text($row, 'customer_name') !== '' ? Cells::text($row, 'customer_name') : Cells::text($row, 'title')), 'meta' => 'Voorraad nog niet afgeboekt', 'route' => '/werkorders/'.Cells::text($row, 'id')]);
        }
        if ($user->hasRight('offertes.bewerken') && $this->modules->isOn('offertes')) {
            $quotes = fn (): Builder => $this->base('quotes')->whereNull('deleted_at')->whereNull('archived_at')
                ->when(! $user->hasRight('offertes.alle'), static fn (Builder $own): Builder => $own->where('owner_id', $user->id));
            $label = static fn (object $row): string => Cells::text($row, 'number').' · '.(Cells::text($row, 'customer_name') !== '' ? Cells::text($row, 'customer_name') : Cells::text($row, 'title'));
            // The task counts the quotes of all colleagues for whoever may see them, so its link opens that list too.
            $all = $user->hasRight('offertes.alle') ? '&alle=1' : '';
            // The customer said yes and is waiting, so the one waiting longest comes first (Melding: TAK-0541).
            $tasks[] = $this->task('offerte-opvolgen', 'Akkoord, nog niets mee gedaan', QuoteStates::only($quotes(), QuoteStates::UNSTARTED), '/offertes?status='.QuoteStates::UNSTARTED.$all, ['id', 'number', 'customer_name', 'title', 'responded_at'],
                static fn (object $row): array => ['label' => $label($row), 'meta' => 'Akkoord op '.LocalDay::label(Cells::text($row, 'responded_at')), 'route' => '/offertes/'.Cells::text($row, 'id')], 'responded_at');
            $tasks[] = $this->task('offerte-vernieuwen', 'Klant vraagt een nieuwe offerte', QuoteStates::renewalRequested($quotes()), '/offertes?status='.QuoteStates::EXPIRED.$all, ['id', 'number', 'customer_name', 'title', 'renewal_requested_at'],
                static fn (object $row): array => ['label' => $label($row), 'meta' => 'Gevraagd op '.LocalDay::label(Cells::text($row, 'renewal_requested_at')), 'route' => '/offertes/'.Cells::text($row, 'id')], 'renewal_requested_at');
        }
        if ($user->hasRight('verkooporders.bewerken') && $this->modules->isOn('webshop')) {
            $query = $this->base('web_orders')->where('status', 'nieuw');
            $amounts = $user->hasRight('gegevens.projectbedragen');
            $tasks[] = $this->task('bestellingen', 'Webshopbestellingen verwerken', $query, '/bestellingen', ['id', 'number', 'name', 'total_incl_cents', 'created_at'],
                static fn (object $row): array => ['label' => Cells::text($row, 'number').' · '.Cells::text($row, 'name'), 'meta' => LocalDay::label(Cells::text($row, 'created_at')).($amounts ? ' · € '.number_format(Cells::int($row, 'total_incl_cents') / 100, 2, ',', '.') : ''), 'route' => '/bestellingen/'.Cells::text($row, 'id')]);
            // Phone and mail orders that are paid in advance; an unpaid order of the shop lapses by itself (Melding: TAK-0544).
            $tasks[] = $this->task('wacht-op-betaling', 'Verkooporders die wachten op betaling', WebOrder::awaitingPayment($this->base('web_orders'))->whereNull('archived_at')->where('source', '!=', WebOrder::SOURCE_SHOP), '/bestellingen?betaling=wacht', ['id', 'number', 'name', 'created_at'],
                static fn (object $row): array => ['label' => Cells::text($row, 'number').' · '.Cells::text($row, 'name'), 'meta' => 'Besteld op '.LocalDay::label(Cells::text($row, 'created_at')), 'route' => '/bestellingen/'.Cells::text($row, 'id')], 'created_at');
        }
        if ($user->hasRight('verkooporders.terugbetalen') && $this->modules->isOn('webshop')) {
            // The customer waits for this money (Melding: TAK-0529): refused by the provider, or not taken by it for a day (a wrong key). A refusal
            // is off the list once the same money (or more) was asked back again, and after a month: then it was settled another way.
            $query = $this->base('web_order_refunds')->where(fn (Builder $either): Builder => $either
                ->where(fn (Builder $late): Builder => $late->where('status', 'aangevraagd')->where('created_at', '<', now()->subHours(self::REFUND_HOURS)))
                ->orWhere(fn (Builder $failed): Builder => $failed->where('status', 'mislukt')->where('created_at', '>', now()->subDays(self::REFUND_FAILED_DAYS))
                    ->whereNotExists(fn (Builder $again): Builder => $again->selectRaw('1')->from('web_order_refunds as later')->where('later.tenant_id', $this->tenancy->id())
                        ->whereColumn('later.web_order_id', 'web_order_refunds.web_order_id')->whereColumn('later.created_at', '>', 'web_order_refunds.created_at')
                        ->whereColumn('later.provider_payment_id', 'web_order_refunds.provider_payment_id')->whereColumn('later.amount_cents', '>=', 'web_order_refunds.amount_cents')->where('later.status', '!=', 'mislukt'))));
            $tasks[] = $this->task('terugbetaling-mislukt', 'Terugbetalingen die niet zijn gelukt', $query, '/bestellingen', ['web_order_id', 'status', 'created_at'],
                function (object $row): array {
                    $number = $this->base('web_orders')->where('id', Cells::text($row, 'web_order_id'))->value('number');

                    return ['label' => is_string($number) ? $number : '', 'meta' => (Cells::text($row, 'status') === 'mislukt' ? 'Mislukt' : 'Nog niet verstuurd').', gevraagd op '.LocalDay::label(Cells::text($row, 'created_at')), 'route' => '/bestellingen/'.Cells::text($row, 'web_order_id')];
                });
        }
        if ($user->hasRight('facturen.bewerken') && $this->modules->isOn('webshop')) {
            $query = PaidBack::uncredited($this->base('web_orders')->where('payment_method', 'online'));
            $tasks[] = $this->task('terugbetaald-crediteren', 'Terugbetaald, nog niet gecrediteerd', $query, '/bestellingen', ['id', 'number', 'name', 'updated_at'],
                static fn (object $row): array => ['label' => Cells::text($row, 'number').' · '.Cells::text($row, 'name'), 'meta' => 'Maak een creditnota bij de factuur', 'route' => '/bestellingen/'.Cells::text($row, 'id')]);
            // Orders on account (paid orders are invoiced at payment, so they are skipped) with a shipment older than 30 days that was never invoiced for real: still a concept or no invoice at all (TAK-0045).
            $query = $this->base('web_orders')->where('status', '!=', 'geannuleerd')->whereNull('paid_at')->whereExists(function (Builder $shipment): void {
                $shipment->selectRaw('1')->from('web_order_shipments as s')->whereColumn('s.web_order_id', 'web_orders.id')->where('s.tenant_id', $this->tenancy->id())
                    ->where('s.created_at', '<', now()->subDays(self::NOT_INVOICED_DAYS))
                    ->whereNotExists(function (Builder $invoice): void {
                        $invoice->selectRaw('1')->from('invoices as i')->whereColumn('i.web_order_id', 'web_orders.id')->where('i.tenant_id', $this->tenancy->id())->where('i.kind', 'factuur')->where('i.status', '!=', 'concept')
                            ->where(static function (Builder $match): void {
                                $match->whereNull('i.web_order_shipment_id')->orWhereColumn('i.web_order_shipment_id', 's.id');
                            });
                    });
            });
            $tasks[] = $this->task('nog-niet-gefactureerd', 'Geleverd, nog niet gefactureerd', $query, '/bestellingen', ['id', 'number', 'name', 'updated_at'],
                static fn (object $row): array => ['label' => Cells::text($row, 'number').' · '.Cells::text($row, 'name'), 'meta' => 'Laatst gewijzigd '.LocalDay::label(Cells::text($row, 'updated_at')), 'route' => '/bestellingen/'.Cells::text($row, 'id')]);
        }
        if ($user->hasRight('facturen.bewerken') && $this->modules->isOn('facturen')) {
            // Invoices of an instalment that wait for a check before they go to the customer (ADR 0176).
            $query = $this->base('invoices')->where('kind', 'factuur')->where('status', 'concept')->where(fn (Builder $either): Builder => $either->whereNotNull('deposit->instalment_id')
                ->orWhere(fn (Builder $final): Builder => $final->where('source', '!=', 'meerwerk')->whereIn('quote_id', $this->base('quote_instalments')->select('quote_id'))));
            $tasks[] = $this->task('termijn-controleren', 'Termijnfacturen controleren en versturen', $query, '/facturen', ['id', 'customer_name', 'reference'],
                static fn (object $row): array => ['label' => Cells::text($row, 'reference').' · '.Cells::text($row, 'customer_name'), 'meta' => 'Staat klaar als concept', 'route' => '/facturen/'.Cells::text($row, 'id')]);
            // Final invoices the customer does not have yet, deposit invoices included. One whose mail failed is a task of its own (FailedMails).
            $query = Invoice::undelivered($this->base('invoices'))->whereNull('archived_at')->whereNull('send_error');
            $tasks[] = $this->task('facturen-versturen', 'Facturen versturen', $query, '/facturen?status=niet_verstuurd', ['id', 'number', 'customer_name'],
                static fn (object $row): array => ['label' => Cells::text($row, 'number').' · '.Cells::text($row, 'customer_name'), 'meta' => 'Nog niet naar de klant gestuurd', 'route' => '/facturen/'.Cells::text($row, 'id')]);
        }
        if ($user->hasRight('inkoop.bewerken') && $this->modules->isOn('voorraad')) {
            $query = $this->base('purchase_orders')->where('status', 'concept')->where('origin', 'voorstel');
            $tasks[] = $this->task('bestelvoorstellen', 'Bestelvoorstellen goedkeuren (lage voorraad)', $query, '/bestelvoorstel', ['id', 'number', 'created_at'],
                static fn (object $row): array => ['label' => Cells::text($row, 'number'), 'meta' => 'Voorgesteld '.LocalDay::label(Cells::text($row, 'created_at')), 'route' => '/inkooporders/'.Cells::text($row, 'id')]);
        }
        if ($user->hasRight('inkoop.bewerken') && ($this->modules->isOn('voorraad') || $this->modules->isOn('webshop'))) {
            // Supplier deliveries that need a look (Melding: TAK-0649): a problem at the carrier, a parcel that cannot be followed,
            // or no news for days. A parcel somebody handles by hand is left out.
            $stuck = $this->base('purchase_orders')->whereIn('status', ['besteld', 'deels_ontvangen'])
                ->whereExists(fn (Builder $parcel): Builder => $parcel->selectRaw('1')->from('purchase_order_parcels as p')->whereColumn('p.order_id', 'purchase_orders.id')->where('p.tenant_id', $this->tenancy->id())->whereNull('p.manual_status')
                    ->where(static fn (Builder $either): Builder => $either->whereIn('p.status', ['probleem', 'afhaalpunt'])->orWhere('p.error', '!=', '')
                        ->orWhere(static fn (Builder $silent): Builder => $silent->whereIn('p.status', ['', 'aangemeld'])->where('p.created_at', '<', now()->subDays(self::PARCEL_SILENT_DAYS)))));
            $tasks[] = $this->task('levering-controleren', 'Leveringen van leveranciers met een probleem of zonder nieuws', $stuck, '/inkooporders', ['id', 'number', 'ordered_at'],
                static fn (object $row): array => ['label' => Cells::text($row, 'number'), 'meta' => 'Kijk bij Track & trace', 'route' => '/inkooporders/'.Cells::text($row, 'id')], 'ordered_at');
            // The supplier got the link to enter tracking (Melding: TAK-0650), but nothing came while a customer waits for it.
            $silent = $this->base('purchase_orders')->whereNotNull('web_order_id')->where('status', 'besteld')->where('supplier_link_expires_at', '>', now())->where('mail_sent_at', '<', now()->subDays(self::SUPPLIER_SILENT_DAYS))
                ->whereNotExists(fn (Builder $parcel): Builder => $parcel->selectRaw('1')->from('purchase_order_parcels as p')->whereColumn('p.order_id', 'purchase_orders.id')->where('p.tenant_id', $this->tenancy->id()));
            $tasks[] = $this->task('geen-track-trace', 'Leverancier gaf nog geen track & trace door', $silent, '/inkooporders', ['id', 'number', 'mail_sent_at'],
                static fn (object $row): array => ['label' => Cells::text($row, 'number'), 'meta' => 'Gemaild op '.LocalDay::label(Cells::text($row, 'mail_sent_at')), 'route' => '/inkooporders/'.Cells::text($row, 'id')], 'mail_sent_at');
        }
        if ($user->hasRight('artikelen.bewerken') && $this->modules->isOn('voorraad')) {
            $withoutCategory = $this->base('articles')->whereNull('archived_at')->whereNull('category_id')->where('is_group', false);
            if ($user->hasRight('gegevens.inkoopprijzen')) {
                // Choosing the supplier of an article also asks for the right to purchase prices.
                $noSupplier = $this->base('articles')->whereIn('id', $this->stock->belowMinimumWithoutSupplier()->select('levels.article_id'));
                $tasks[] = $this->task('zonder-leverancier', 'Artikelen onder het minimum zonder voorkeursleverancier', $noSupplier, '/artikelen/voorraad?show=zonder-leverancier', [], null);
            }
            // The app cannot archive these itself: the composed product would lose a part (Melding: TAK-0589).
            $usedUp = $this->base('articles')->whereNull('archived_at')->where('phase_out', true)
                ->whereNotExists(fn (Builder $level): Builder => $level->selectRaw('1')->from('stock_levels as l')->whereColumn('l.article_id', 'articles.id')->where('l.tenant_id', $this->tenancy->id())->where('l.on_hand', '>', 0))
                ->whereExists(fn (Builder $part): Builder => $part->selectRaw('1')->from('article_components as c')->join('articles as product', 'product.id', '=', 'c.article_id')
                    ->whereColumn('c.component_id', 'articles.id')->where('c.tenant_id', $this->tenancy->id())->where('product.tenant_id', $this->tenancy->id())->whereNull('product.archived_at'));
            $tasks[] = $this->task('uitlopend-onderdeel', 'Uitlopende onderdelen die op zijn: vervang ze in het samengestelde product', $usedUp, '/artikelen/overzicht?uitlopend=1', ['id', 'code', 'name'],
                static fn (object $row): array => ['label' => Cells::text($row, 'code').' · '.Cells::text($row, 'name'), 'meta' => 'Zit nog in een samengesteld product', 'route' => '/artikelen/artikel/'.Cells::text($row, 'id')]);
            $tasks[] = $this->task('zonder-categorie', 'Artikelen zonder categorie indelen', $withoutCategory, '/artikelen/overzicht', [], null);
        }

        return array_values(array_filter($tasks, static fn (array $task): bool => $task['count'] > 0));
    }

    private function base(string $table): Builder
    {
        return DB::table($table)->where('tenant_id', $this->tenancy->id());
    }

    /**
     * @param  list<string>  $columns  Empty for a task that is only a number.
     * @param  (\Closure(object): array{label: string, meta: string, route: string})|null  $line
     * @param  string|null  $oldestBy  The column to show the oldest first by; null shows the newest rows.
     * @return array{key: string, title: string, count: int, route: string, items: list<array{label: string, meta: string, route: string}>}
     */
    private function task(string $key, string $title, Builder $query, string $route, array $columns, ?\Closure $line, ?string $oldestBy = null): array
    {
        $count = (clone $query)->count();
        $items = [];
        if ($line !== null && $count > 0) {
            foreach ((clone $query)->orderBy($oldestBy ?? 'created_at', $oldestBy === null ? 'desc' : 'asc')->limit(self::LINES)->get($columns) as $row) {
                $items[] = $line($row);
            }
        }

        return ['key' => $key, 'title' => $title, 'count' => $count, 'route' => $route, 'items' => $items];
    }
}
