<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\WorkOrders\AppointmentMailer;
use App\Domains\WorkOrders\Appointments;
use App\Domains\WorkOrders\WorkLog;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderInvoicer;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The appointment link of a work order for the planner (ADR 0081): make it, withdraw it, and mail it to the customer.
 * Every answer is the whole work order, as the detail screen shows it.
 */
final class AppointmentController
{
    public function __construct(
        private readonly Appointments $appointments,
        private readonly AuditLog $audit,
        private readonly WorkLog $log,
        private readonly WorkOrderInvoicer $invoicer,
    ) {}

    /** POST /api/workorders/{workOrder}/share */
    public function share(Request $request, WorkOrder $workOrder): JsonResponse
    {
        $hadLink = $workOrder->share_hash !== null;
        $shared = $this->appointments->share($workOrder);
        if (! $hadLink) {
            $this->audit->record('afspraaklink_gemaakt', $this->actor($request)->id, ['work_order' => $shared->id, 'number' => $shared->number]);
        }

        return $this->answer($request, $shared);
    }

    /** DELETE /api/workorders/{workOrder}/share */
    public function unshare(Request $request, WorkOrder $workOrder): JsonResponse
    {
        $this->appointments->unshare($workOrder);
        $this->audit->record('afspraaklink_ingetrokken', $this->actor($request)->id, ['work_order' => $workOrder->id, 'number' => $workOrder->number]);

        return $this->answer($request, $workOrder);
    }

    /** GET /api/workorders/{workOrder}/appointment-mail: the mail as the screen shows it before sending. */
    public function draft(WorkOrder $workOrder, AppointmentMailer $mailer): JsonResponse
    {
        return new JsonResponse($mailer->draft($workOrder), 200, ['Cache-Control' => 'no-store']);
    }

    /** POST /api/workorders/{workOrder}/send: the appointment with the link to the customer. */
    public function send(SendAppointmentRequest $request, WorkOrder $workOrder, AppointmentMailer $mailer): JsonResponse
    {
        $to = $request->recipients();
        $sent = $mailer->send($workOrder, $to, $request->optionalText('subject'), $request->optionalText('message'), $request->user());
        $this->audit->record('afspraak_verstuurd', $this->actor($request)->id, ['work_order' => $sent->id, 'number' => $sent->number, 'recipients' => count($to)]);

        return $this->answer($request, $sent);
    }

    private function answer(Request $request, WorkOrder $workOrder): JsonResponse
    {
        $fresh = WorkOrder::query()->select(WorkOrder::COLUMNS)->whereKey($workOrder->id)->firstOrFail();

        return new JsonResponse(ShowWorkOrderController::payload($request, $fresh, $this->log, $this->invoicer));
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
