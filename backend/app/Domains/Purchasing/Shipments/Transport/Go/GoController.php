<?php

namespace App\Domains\Purchasing\Shipments\Transport\Go;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\Shipments\Transport\TransportOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GO! Express (Melding: TAK-0035): the link in Beheer > Koppelingen (show, save, test the login) and per transport
 * order the state, registering, the label and cancelling. A GO! error answers 422 (or 409) with GO!'s own text.
 */
final class GoController
{
    public function settings(GoSettings $settings): JsonResponse
    {
        return new JsonResponse(['go' => $settings->view()]);
    }

    public function saveSettings(GoSettingsRequest $request, GoSettings $settings, AuditLog $audit): JsonResponse
    {
        $password = $request->password();
        $settings->save($request->config(), $password);
        $config = $settings->config();
        $audit->record('go_express.updated', $this->actor($request)->id, ['enabled' => $config['enabled'], 'test' => $config['test'], 'password_changed' => $password !== null && $password !== '']);

        return new JsonResponse(['go' => $settings->view()]);
    }

    public function test(GoClient $client, GoSettings $settings): JsonResponse
    {
        try {
            $client->check();
        } catch (GoError $error) {
            return new JsonResponse(['message' => $error->getMessage()], 422);
        }

        return new JsonResponse(['ok' => true, 'test' => $settings->config()['test']]);
    }

    public function show(TransportOrder $transportOrder, GoShipments $go): JsonResponse
    {
        return new JsonResponse($go->view($transportOrder));
    }

    public function register(GoRegisterRequest $request, TransportOrder $transportOrder, GoShipments $go, AuditLog $audit): JsonResponse
    {
        try {
            $go->register($transportOrder, $request->registration(), $request->boolean('confirm_oversize'), $request->boolean('confirm_pending'));
        } catch (GoError $error) {
            return new JsonResponse(['message' => $error->getMessage(), 'code' => $error->reason], in_array($error->status, [409, 500], true) ? $error->status : 422);
        }
        $audit->record('go_express.registered', $this->actor($request)->id, ['number' => $transportOrder->number, 'reference' => $transportOrder->carrier_reference]);

        return new JsonResponse($go->view($transportOrder));
    }

    public function cancel(Request $request, TransportOrder $transportOrder, GoShipments $go, AuditLog $audit): JsonResponse
    {
        try {
            $go->cancel($transportOrder);
        } catch (GoError $error) {
            return new JsonResponse(['message' => $error->getMessage(), 'code' => $error->reason], in_array($error->status, [409, 500], true) ? $error->status : 422);
        }
        $audit->record('go_express.cancelled', $this->actor($request)->id, ['number' => $transportOrder->number, 'reference' => $transportOrder->carrier_reference]);

        return new JsonResponse($go->view($transportOrder));
    }

    public function label(TransportOrder $transportOrder, GoShipments $go): Response|JsonResponse
    {
        $pdf = $go->label($transportOrder);
        if ($pdf === null) {
            return new JsonResponse(['message' => 'Er is geen label van GO! voor deze transportopdracht.'], 404);
        }

        return new Response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="GO-'.preg_replace('/[^A-Za-z0-9-]/', '', $transportOrder->carrier_reference).'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function actor(Request $request): User
    {
        /** @var User $actor */
        $actor = $request->user();

        return $actor;
    }
}
