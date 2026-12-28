<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Stock\ComponentDemand;
use App\Domains\Stock\ReservationOwners;
use App\Domains\Stock\StockReservation;
use Illuminate\Http\JsonResponse;

/**
 * Artikelen > Gereserveerd: every reservation with the article and who it is for, newest change first, searched and paged.
 * The parts held for composed products that still have to be made (Melding: TAK-0373) come first: they are what has to be
 * made or bought. The customer is there only for whoever may read work orders or orders (Melding: TAK-0543).
 */
final class ListReservationsController
{
    public function __invoke(ListReservationsRequest $request, ArticleDirectory $articles, ComponentDemand $demand, ReservationOwners $owners): JsonResponse
    {
        $query = StockReservation::query()->select(['id', 'article_id', 'work_order_id', 'web_order_id', 'quantity', 'updated_at']);
        $held = $demand->ofPart(null);
        if ($request->search() !== '') {
            $query->whereIn('article_id', $articles->stockSearch($request->search()));
            $matching = $articles->stockSearch($request->search())->whereIn('id', array_values(array_unique(array_column($held, 'article_id'))))->pluck('id', 'id')->all();
            $held = array_values(array_filter($held, static fn (array $part): bool => isset($matching[$part['article_id']])));
        }
        $offset = ($request->pageNumber() - 1) * $request->perPage();
        $parts = array_slice($held, $offset, $request->perPage());
        $total = $query->count() + count($held);
        $reservations = $query->orderByDesc('updated_at')->orderBy('id')
            ->offset(max(0, $offset - count($held)))->limit($request->perPage() - count($parts))->get()->all();

        $found = $articles->byIds(array_values(array_unique([
            ...array_column($parts, 'article_id'), ...array_column($parts, 'composed_id'),
            ...array_map(static fn (StockReservation $reservation): string => $reservation->article_id, $reservations),
        ])));
        $holders = $owners->of(
            [...array_column($parts, 'work_order_id'), ...array_map(static fn (StockReservation $reservation): ?string => $reservation->work_order_id, $reservations)],
            [...array_column($parts, 'web_order_id'), ...array_map(static fn (StockReservation $reservation): ?string => $reservation->web_order_id, $reservations)],
            $request->user(),
        );

        $data = [];
        foreach ($parts as $part) {
            $data[] = ReservationData::ofPart($part, $found[$part['composed_id']]['code'] ?? '', $found[$part['article_id']] ?? null, $holders[$part['work_order_id'] ?? (string) $part['web_order_id']] ?? null);
        }
        foreach ($reservations as $reservation) {
            $data[] = ReservationData::of($reservation, $found[$reservation->article_id] ?? null, $holders[$reservation->work_order_id ?? (string) $reservation->web_order_id] ?? null);
        }

        return new JsonResponse(['data' => $data, 'total' => $total, 'page' => $request->pageNumber(), 'per_page' => $request->perPage()]);
    }
}
