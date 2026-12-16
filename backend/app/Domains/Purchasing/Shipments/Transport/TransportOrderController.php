<?php

namespace App\Domains\Purchasing\Shipments\Transport;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\Shipments\Shipment;
use App\Domains\Purchasing\Shipments\ShipmentData;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Transport orders of a shipment (Melding: TAK-0088): make, change, delete, mail, download the PDF and put the freight
 * on the received goods. Every answer is the whole shipment, so the screen redraws from one response.
 */
final class TransportOrderController
{
    public function store(TransportOrderRequest $request, Shipment $shipment, TransportOrders $orders, ShipmentData $data, AuditLog $audit): JsonResponse
    {
        $order = $orders->create($shipment, $request->fields(), $this->actor($request)->id);
        $audit->record('purchasing.transport_order_created', $this->actor($request)->id, ['number' => $order->number, 'shipment' => $shipment->number]);

        return new JsonResponse($data->detail($shipment), 201);
    }

    public function update(TransportOrderRequest $request, TransportOrder $transportOrder, TransportOrders $orders, ShipmentData $data, AuditLog $audit): JsonResponse
    {
        $orders->update($transportOrder, $request->fields());
        $audit->record('purchasing.transport_order_updated', $this->actor($request)->id, ['number' => $transportOrder->number]);

        return new JsonResponse($data->detail(Shipment::query()->findOrFail($transportOrder->shipment_id)));
    }

    public function destroy(TransportOrder $transportOrder, TransportOrders $orders, ShipmentData $data): JsonResponse
    {
        $orders->delete($transportOrder);

        return new JsonResponse($data->detail(Shipment::query()->findOrFail($transportOrder->shipment_id)));
    }

    public function draft(TransportOrder $transportOrder, TransportOrderMailer $mailer): JsonResponse
    {
        return new JsonResponse($mailer->draft($transportOrder));
    }

    public function send(TransportOrderSendRequest $request, TransportOrder $transportOrder, TransportOrderMailer $mailer, ShipmentData $data): JsonResponse
    {
        $to = $request->filled('to') ? $request->string('to')->toString() : null;
        $subject = $request->filled('subject') ? $request->string('subject')->toString() : null;
        $text = $request->filled('text') ? $request->string('text')->toString() : null;
        $mailer->send($transportOrder, $to, $subject, $text, $request->boolean('resend'), $this->actor($request)->id);

        return new JsonResponse($data->detail(Shipment::query()->findOrFail($transportOrder->shipment_id)));
    }

    public function pdf(TransportOrder $transportOrder, TransportOrderPdf $pdf): Response
    {
        return new Response($pdf->render($transportOrder), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$pdf->fileName($transportOrder).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function applyFreight(Shipment $shipment, TransportOrders $orders, ShipmentData $data, AuditLog $audit, Request $request): JsonResponse
    {
        $result = $orders->applyFreight($shipment);
        $audit->record('purchasing.shipment_freight_applied', $this->actor($request)->id, ['shipment' => $shipment->number, 'layers' => $result['layers'], 'amount_cents' => $result['amount_cents']]);

        return new JsonResponse([...$data->detail($shipment), 'applied' => $result]);
    }

    private function actor(Request $request): User
    {
        /** @var User $actor */
        $actor = $request->user();

        return $actor;
    }
}
