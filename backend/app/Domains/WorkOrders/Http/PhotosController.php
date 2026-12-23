<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderPhotos;
use App\Domains\WorkOrders\WorkOrderRefused;
use App\Models\User;
use App\Support\Http\Idempotency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Photos of a work order for staff (ADR 0081): list, add (multipart `photo`, optional `thumb`), change, delete and the
 * picture itself (`?thumb=1` for the thumbnail).
 */
final class PhotosController
{
    public function __construct(private readonly WorkOrderPhotos $photos, private readonly AuditLog $audit) {}

    /** GET /api/workorders/{workOrder}/photos */
    public function index(WorkOrder $workOrder): JsonResponse
    {
        return new JsonResponse([
            'data' => $this->photos->list($workOrder->id),
            'max' => WorkOrderPhotos::MAX_PER_WORK_ORDER,
            'kinds' => WorkOrderPhotos::KINDS,
        ], 200, ['Cache-Control' => 'no-store']);
    }

    /** POST /api/workorders/{workOrder}/photos; with an `Idempotency-Key` a retry after a lost answer adds the photo once. */
    public function store(PhotoUploadRequest $request, WorkOrder $workOrder): JsonResponse
    {
        $actor = $this->actor($request);
        $bytes = $request->bytes('photo') ?? '';
        $thumb = $request->bytes('thumb');
        $details = $request->details();
        $fingerprint = hash('sha256', implode('|', [$workOrder->id, json_encode($details, JSON_THROW_ON_ERROR), hash('sha256', $bytes)]));

        return Idempotency::once($request, 'workorders.photos.store', $actor->id, $fingerprint, function () use ($workOrder, $bytes, $thumb, $details, $actor): JsonResponse {
            $photo = $this->photos->add($workOrder, $bytes, $thumb, $details, $actor);
            $this->audit->record('foto_toegevoegd', $actor->id, ['work_order' => $workOrder->id, 'photo' => $photo->id, 'kind' => $photo->kind]);

            return new JsonResponse([...WorkOrderPhotos::describe($photo), 'uploaded_by' => ['id' => $actor->id, 'name' => $actor->name]], 201);
        });
    }

    /** PATCH /api/workorders/{workOrder}/photos/{photo} */
    public function update(PhotoUpdateRequest $request, WorkOrder $workOrder, string $photo): JsonResponse
    {
        $saved = $this->photos->update($workOrder->id, $photo, $request->details());

        return new JsonResponse(WorkOrderPhotos::describe($saved));
    }

    /** DELETE /api/workorders/{workOrder}/photos/{photo} */
    public function destroy(Request $request, WorkOrder $workOrder, string $photo): JsonResponse
    {
        $this->photos->remove($workOrder->id, $photo);
        $this->audit->record('foto_verwijderd', $this->actor($request)->id, ['work_order' => $workOrder->id, 'photo' => $photo]);

        return new JsonResponse(['ok' => true]);
    }

    /** GET /api/workorders/{workOrder}/photos/{photo}: the picture; a photo never changes, so the browser may keep it a day. */
    public function show(Request $request, WorkOrder $workOrder, string $photo): Response
    {
        $file = $this->photos->file($photo, $request->boolean('thumb'), $workOrder->id);
        if ($file === null) {
            throw WorkOrderRefused::because('photo_not_found');
        }

        return self::picture($file, 'private, max-age=86400');
    }

    /**
     * @param  array{bytes: string, mime: string}  $file
     */
    public static function picture(array $file, string $cacheControl): Response
    {
        return new Response($file['bytes'], 200, [
            'Content-Type' => $file['mime'], 'Content-Disposition' => 'inline', 'Cache-Control' => $cacheControl, 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
