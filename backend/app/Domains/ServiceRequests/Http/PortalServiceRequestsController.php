<?php

namespace App\Domains\ServiceRequests\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Customer;
use App\Domains\Locations\Locations;
use App\Domains\Portal\CustomerPortal;
use App\Domains\ServiceRequests\ServiceRequest;
use App\Domains\ServiceRequests\ServiceRequestPhoto;
use App\Domains\ServiceRequests\ServiceRequestRefused;
use App\Domains\ServiceRequests\ServiceRequests;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Meldingen in Mijn portaal (ADR 0100): the customer sees and makes only own meldingen; a melding of another customer
 * is a 404. The internal note never leaves.
 */
final class PortalServiceRequestsController
{
    public function __construct(private readonly CustomerPortal $portal, private readonly ServiceRequests $requests, private readonly AuditLog $audit) {}

    public function index(Request $request): JsonResponse
    {
        $customer = $this->customer($request);
        $rows = ServiceRequest::query()->select(ServiceRequest::COLUMNS)->where('customer_id', $customer->id)
            ->orderByDesc('created_at')->limit(200)->get();
        $photoCounts = ServiceRequestPhoto::query()->whereIn('request_id', $rows->pluck('id')->all())->selectRaw('request_id, count(*) as total')
            ->groupBy('request_id')->pluck('total', 'request_id')
            ->map(static fn (mixed $total): int => is_numeric($total) ? (int) $total : 0)->all();
        $planned = WorkOrder::query()->whereIn('id', $rows->pluck('work_order_id')->filter()->all())->whereNull('deleted_at')->get(['id', 'planned_date'])
            ->mapWithKeys(static fn (WorkOrder $workOrder): array => [$workOrder->id => $workOrder->planned_date?->toDateString()]);
        // The card of the portal also shows the photo count, the reply and the planned day of the work order.
        $items = $rows->map(static fn (ServiceRequest $item): array => [
            ...ServiceRequests::summary($item),
            'photo_count' => $photoCounts[$item->id] ?? 0,
            'reply' => $item->reply,
            'address' => $item->address,
            'location' => Locations::keyOf($item->address),
            'work_order_planned_date' => $item->work_order_id === null ? null : ($planned[$item->work_order_id] ?? null),
        ])->values()->all();

        return $this->json(['items' => $items]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return $this->json(ServiceRequests::describe($this->own($request, $id), false));
    }

    public function store(CreateServiceRequestRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $item = $this->requests->create($this->customer($request), $user, $request->fields());
        $this->audit->record('melding_aangemaakt', $user->id, ['request_id' => $item->id, 'number' => $item->number, 'kind' => $item->kind]);

        // Read back: a new model lacks the columns the database fills (reply, handled_by_name), which the portal checks (TAK-0122).
        return $this->json(ServiceRequests::describe($this->requests->fresh($item->id), false), 201);
    }

    public function addPhoto(ServiceRequestPhotoRequest $request, string $id): JsonResponse
    {
        $item = $this->own($request, $id);
        $bytes = $request->bytes('photo');
        if ($bytes === null) {
            throw ServiceRequestRefused::because('invalid_photo');
        }
        $photo = $this->requests->addPhoto($item, $bytes, $request->bytes('thumb'));
        $this->audit->record('melding_foto_toegevoegd', $this->user($request)->id, ['request_id' => $item->id, 'photo_id' => $photo->id]);

        return $this->json(ServiceRequests::describe($this->requests->fresh($item->id), false), 201);
    }

    public function removePhoto(Request $request, string $id, string $photo): JsonResponse
    {
        $item = $this->own($request, $id);
        $this->requests->removePhoto($item, $photo);

        return $this->json(ServiceRequests::describe($this->requests->fresh($item->id), false));
    }

    public function photo(Request $request, string $id, string $photo): Response
    {
        $file = $this->requests->photoFile($this->own($request, $id), $photo, $request->boolean('thumb'));
        if ($file === null) {
            throw new NotFoundHttpException;
        }

        return new Response($file['bytes'], 200, ['Content-Type' => $file['mime'], 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function withdraw(Request $request, string $id): JsonResponse
    {
        $item = $this->requests->withdraw($this->own($request, $id));
        $this->audit->record('melding_ingetrokken', $this->user($request)->id, ['request_id' => $item->id]);

        return $this->json(ServiceRequests::describe($item, false));
    }

    private function own(Request $request, string $id): ServiceRequest
    {
        return ServiceRequest::query()->select(ServiceRequest::COLUMNS)->where('customer_id', $this->customer($request)->id)->whereKey($id)->first()
            ?? throw ServiceRequestRefused::because('not_found');
    }

    private function customer(Request $request): Customer
    {
        return $this->portal->requireCustomer($this->user($request));
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        return $user instanceof User ? $user : throw new NotFoundHttpException;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function json(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status, ['Cache-Control' => 'no-store']);
    }
}
