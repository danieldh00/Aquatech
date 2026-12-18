<?php

namespace App\Domains\WorkOrders\Console;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockMovement;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderStock;
use Illuminate\Console\Command;

/**
 * Read-only report (Melding: TAK-0185): work orders whose planned material Gereed booked off more than once, because a
 * later save of a Gereed work order booked the plan again. Lists per work order and article what was planned, what
 * Gereed booked off in total and the excess, so the beheerder can decide on corrections. Changes nothing.
 */
final class DoubleBookedWorkOrdersCommand extends Command
{
    protected $signature = 'werkorders:dubbel-afgeboekt';

    protected $description = 'Toon werkorders waarvan Gereed het geplande materiaal vaker dan één keer afboekte (alleen lezen)';

    public function handle(WorkOrderStock $stock, ArticleDirectory $articles): int
    {
        $rows = StockMovement::query()->whereNotNull('work_order_id')->where('source', 'like', 'gereed:%')
            ->groupBy('work_order_id', 'article_id')
            ->selectRaw('work_order_id, article_id, count(*) as bookings, sum(quantity) as moved')
            ->havingRaw('count(*) > 1')->get();
        if ($rows->isEmpty()) {
            $this->info('Geen werkorders met dubbele afboeking bij Gereed gevonden.');

            return self::SUCCESS;
        }

        $workOrderIds = $rows->pluck('work_order_id')->filter(static fn (mixed $id): bool => is_string($id))->unique()->values()->all();
        $workOrders = WorkOrder::query()->select(['id', 'number', 'status', 'data', 'deleted_at'])->whereIn('id', $workOrderIds)->get()->keyBy('id');
        $articleIds = array_values(array_unique(array_filter($rows->pluck('article_id')->all(), is_string(...))));
        $articleRows = $articles->byIds($articleIds);

        $report = [];
        foreach ($rows as $row) {
            $workOrderId = $row->getAttribute('work_order_id');
            $articleId = $row->getAttribute('article_id');
            $moved = $row->getAttribute('moved');
            $workOrder = is_string($workOrderId) ? $workOrders->get($workOrderId) : null;
            if (! $workOrder instanceof WorkOrder || ! is_string($articleId) || ! is_numeric($moved)) {
                continue;
            }
            $issued = -Quantity::parse((string) $moved);
            $planned = $stock->planned($workOrder)[$articleId] ?? 0;
            $bookings = $row->getAttribute('bookings');
            $report[] = [
                $workOrder->number.($workOrder->deleted_at !== null ? ' (verwijderd)' : ''),
                $workOrder->status,
                $articleRows[$articleId]['code'] ?? $articleId,
                Quantity::format($planned),
                Quantity::format($issued),
                is_numeric($bookings) ? (string) (int) $bookings : '?',
                Quantity::format(max(0, $issued - $planned)),
            ];
        }
        usort($report, static fn (array $left, array $right): int => strcmp($left[0].$left[2], $right[0].$right[2]));
        $this->table(['Werkorder', 'Status', 'Artikel', 'Gepland', 'Afgeboekt bij Gereed', 'Boekingen', 'Te veel afgeboekt'], $report);
        $this->line(count($report).' regel(s). Er is niets gewijzigd; corrigeer de voorraad zelf waar nodig.');

        return self::SUCCESS;
    }
}
