<?php

namespace App\Domains\Stock\Http;

use App\Domains\Stock\Booking\BookArticles;
use App\Domains\Stock\Booking\BookingTooLarge;
use App\Domains\Stock\Quantity;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * GET /api/stock/book-lines?categories[]=&supplier=&articles[]=: the articles of the page "Voorraad boeken" (Melding:
 * TAK-0322; the filter may also be the body of a POST), with stock, purchase price, transport and cost price. Without any filter the list is empty.
 */
final class ListBookLinesController
{
    public function __invoke(BookFilterRequest $request, BookArticles $articles): JsonResponse
    {
        try {
            $lines = $articles->select($request->categoryIds(), $request->supplierId(), $request->articleIds());
        } catch (BookingTooLarge $error) {
            throw ValidationException::withMessages(['categories' => [$error->getMessage()]]);
        }

        return new JsonResponse(['data' => array_map(static fn (array $line): array => [
            'article_id' => $line['id'],
            'code' => $line['code'],
            'name' => $line['name'],
            'unit' => $line['unit'],
            'group_code' => $line['group_code'],
            'group_name' => $line['group_name'],
            'on_hand' => Quantity::format($line['on_hand']),
            'cost_price_cents' => $line['cost_price_cents'],
            'transport_cost_cents' => $line['transport_cost_cents'],
            'landed_cents' => $line['landed_cents'],
        ], $lines)]);
    }
}
