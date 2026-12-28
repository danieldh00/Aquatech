<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Quotes\DocumentKind;
use App\Domains\Settings\CompanyProfile;
use App\Domains\WorkOrders\AppointmentMailer;
use App\Domains\WorkOrders\Appointments;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderRefused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The appointment page without an account (ADR 0081). The token comes in the header `X-Afspraak-Token`, never in the
 * address; the page reads it from the fragment (`#t=`). The customer sees the appointment and the contact details of
 * the company, never the plan of the work, the staff or the material.
 */
final class PublicAppointmentController
{
    public function __construct(private readonly Appointments $appointments, private readonly CompanyProfile $profile) {}

    /** GET /api/public/appointment (`?preview=1`: staff look without marking it as seen). */
    public function show(Request $request): JsonResponse
    {
        $workOrder = $this->workOrder($request);
        if (! $request->boolean('preview')) {
            $this->appointments->markViewed($workOrder);
        }

        return $this->answer($workOrder, ['profile' => $this->contact($workOrder)]);
    }

    /** POST /api/public/appointment/respond: confirm or ask another moment. */
    public function respond(RespondAppointmentRequest $request, AppointmentMailer $mailer, AuditLog $audit): JsonResponse
    {
        $workOrder = $this->workOrder($request);
        $answer = $request->string('answer')->toString();
        $saved = $this->appointments->respond($workOrder, $answer, $request->string('name')->toString(), $request->string('reason')->toString(), [
            'via' => 'link', 'ip' => (string) $request->ip(), 'user_agent' => (string) $request->userAgent(),
        ], $request->shown());
        $audit->record($answer === Appointments::CONFIRMED ? 'afspraak_bevestigd' : 'afspraak_ander_moment', null, ['work_order' => $saved->id, 'number' => $saved->number, 'via' => 'link']);
        $mailer->notifyAnswered($saved);

        return $this->answer($saved);
    }

    /**
     * @throws WorkOrderRefused
     */
    private function workOrder(Request $request): WorkOrder
    {
        $workOrder = $this->appointments->byToken((string) $request->header('X-Afspraak-Token', ''));
        if ($workOrder === null) {
            throw WorkOrderRefused::because('link_unavailable');
        }

        return $workOrder;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function answer(WorkOrder $workOrder, array $extra = []): JsonResponse
    {
        return new JsonResponse(['appointment' => Appointments::publicView($workOrder), ...$extra], 200, [
            'Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer',
        ]);
    }

    /**
     * @return array{company_name: string, phone: string, email: string, website: string}
     */
    private function contact(WorkOrder $workOrder): array
    {
        $profile = $this->profile->get(DocumentKind::find('work_orders', $workOrder->id));

        return ['company_name' => $profile['name'], 'phone' => $profile['phone'], 'email' => $profile['email'], 'website' => $profile['website']];
    }
}
