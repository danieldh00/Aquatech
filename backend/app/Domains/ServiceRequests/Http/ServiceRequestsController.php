<?php

namespace App\Domains\ServiceRequests\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\ServiceRequests\ServiceRequest;
use App\Domains\ServiceRequests\ServiceRequestPhoto;
use App\Domains\ServiceRequests\ServiceRequestRefused;
use App\Domains\ServiceRequests\ServiceRequests;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Meldingen for staff (ADR 0100, right `werkorders`): list (all or only running), one melding with photos and the
 * internal note, answer and status, make a work order.
 */
final class ServiceRequestsController
{
    public function __construct(private readonly ServiceRequests $requests, private readonly AuditLog $audit) {}

    public function index(Request $request): JsonResponse
    {
        $rows = ServiceRequest::query()->select(ServiceRequest::COLUMNS)
            ->when($request->boolean('open'), fn ($query) => $query->whereIn('status', ServiceRequest::OPEN))
            ->orderByDesc('created_at')->limit(500)->get();
        $photoCounts = ServiceRequestPhoto::query()->whereIn('request_id', $rows->pluck('id')->all())
            ->selectRaw('request_id, count(*) as total')->groupBy('request_id')->pluck('total', 'request_id')
            ->map(static fn (mixed $total): int => is_numeric($total) ? (int) $total : 0)->all();
        // The list shows the address and the photo count without opening the melding.
        $items = $rows->map(static fn (ServiceRequest $item): array => [
            ...ServiceRequests::summary($item),
            'address' => $item->address,
            'photo_count' => $photoCounts[$item->id] ?? 0,
        ])->values()->all();

        return new JsonResponse(['items' => $items, 'kinds' => ServiceRequest::KINDS, 'statuses' => ServiceRequest::STATUSES], 200, ['Cache-Control' => 'no-store']);
    }

    public function show(string $id): JsonResponse
    {
        return new JsonResponse(ServiceRequests::describe($this->find($id), true), 200, ['Cache-Control' => 'no-store']);
    }

    public function update(UpdateServiceRequestRequest $request, string $id): JsonResponse
    {
        $item = $this->requests->update($this->find($id), $request->fields(), $this->user($request));
        $this->audit->record('melding_bijgewerkt', $this->user($request)->id, ['request_id' => $item->id, 'number' => $item->number, 'status' => $item->status]);

        return new JsonResponse(ServiceRequests::describe($item, true));
    }

    public function toWorkOrder(Request $request, string $id): JsonResponse
    {
        $assignee = $request->input('assignee_id');
        if ($assignee !== null && (! is_string($assignee) || ! preg_match('/^[0-9a-f-]{36}$/i', $assignee))) {
            return new JsonResponse(['message' => 'Onbekende medewerker.', 'errors' => ['assignee_id' => ['Onbekende medewerker.']]], 422);
        }
        $user = $this->user($request);
        if ($assignee !== null && ! $user->hasRight('planning.bewerken')) {
            throw new AccessDeniedHttpException;
        }
        $done = $this->requests->toWorkOrder($this->find($id), $assignee, $user);
        $this->audit->record('melding_werkorder', $user->id, ['request_id' => $done['request']->id, 'number' => $done['request']->number, 'work_order_id' => $done['work_order_id']]);

        return new JsonResponse([
            'request' => ServiceRequests::describe($done['request'], true), 'work_order_id' => $done['work_order_id'], 'photos_copied' => $done['photos_copied'],
        ], 201);
    }

    public function photo(Request $request, string $id, string $photo): Response
    {
        $file = $this->requests->photoFile($this->find($id), $photo, $request->boolean('thumb'));
        if ($file === null) {
            throw new NotFoundHttpException;
        }

        return new Response($file['bytes'], 200, ['Content-Type' => $file['mime'], 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function find(string $id): ServiceRequest
    {
        return ServiceRequest::query()->select(ServiceRequest::COLUMNS)->whereKey($id)->first() ?? throw ServiceRequestRefused::because('not_found');
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        return $user instanceof User ? $user : throw new NotFoundHttpException;
    }
}
