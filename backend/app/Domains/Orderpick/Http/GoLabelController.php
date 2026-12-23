<?php

namespace App\Domains\Orderpick\Http;

use App\Domains\Orderpick\GoLabels;
use App\Domains\Orderpick\OrderSource;
use App\Domains\Orderpick\PickOrder;
use App\Domains\Orderpick\ShipmentRefused;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The GO! Express label of an order in the orderpick app (TAK-0042): the state, the proposal of the colli, registering
 * with GO! and the label PDF. Only after "Picken afronden". The tenant filter is the model scope; an unknown order is 404.
 */
final class GoLabelController
{
    public function show(string $order, OrderSource $orders, GoLabels $labels): JsonResponse
    {
        $found = $orders->find($order) ?? throw new ShipmentRefused(404, 'not_found');

        return new JsonResponse(['go' => $this->answer($found, $labels, $labels->state($found))], 200, ['Cache-Control' => 'no-store']);
    }

    public function prepare(GoLabelRequest $request, string $order, OrderSource $orders, GoLabels $labels): JsonResponse
    {
        $found = $orders->find($order) ?? throw new ShipmentRefused(404, 'not_found');

        return new JsonResponse(['go' => $this->answer($found, $labels, $labels->prepare($found, $request->quantities(), $this->actor($request)->id))], 200, ['Cache-Control' => 'no-store']);
    }

    public function register(GoLabelRequest $request, string $order, OrderSource $orders, GoLabels $labels): JsonResponse
    {
        $found = $orders->find($order) ?? throw new ShipmentRefused(404, 'not_found');
        $state = $labels->register($found, $request->units(), $request->boolean('confirm_oversize'), $request->boolean('confirm_pending'), $this->actor($request)->id);

        return new JsonResponse(['go' => $this->answer($found, $labels, $state)], 200, ['Cache-Control' => 'no-store']);
    }

    public function label(string $order, OrderSource $orders, GoLabels $labels): Response
    {
        $found = $orders->find($order) ?? throw new ShipmentRefused(404, 'not_found');
        $pdf = $labels->label($found) ?? throw new ShipmentRefused(404, 'go_no_label');

        return PdfResponse::make($pdf, 'GO-label '.$found->number.'.pdf');
    }

    /**
     * Every answer has the same shape: whether the step applies, and the state.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function answer(PickOrder $order, GoLabels $labels, array $state): array
    {
        return ['available' => $labels->available($order), ...$state];
    }

    private function actor(Request $request): User
    {
        /** @var User $actor */
        $actor = $request->user();

        return $actor;
    }
}
