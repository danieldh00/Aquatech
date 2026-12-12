<?php

namespace App\Domains\WorkOrders;

use App\Domains\Articles\Media\ImageCleaner;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Photos of a work order (ADR 0081): before, during and at delivery, made on the phone. The browser shrinks the picture
 * and makes a thumbnail; the server checks both on their content, strips the metadata (place, camera) and keeps the
 * bytes encrypted. `customer_visible` decides whether the customer sees a photo in the portal.
 */
final class WorkOrderPhotos
{
    public const array KINDS = ['voor' => 'Voor', 'tijdens' => 'Tijdens', 'oplevering' => 'Oplevering'];

    /** Picture types that are kept (the check constraint of the table has the same list). */
    public const array MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public const int MAX_PER_WORK_ORDER = 100;

    public const int MAX_THUMB_BYTES = 300_000;

    public const int MAX_THUMB_SIDE = 1024;

    /**
     * Photos of a work order, oldest first, without bytes.
     *
     * @return list<array<string, mixed>>
     */
    public function list(string $workOrderId, bool $customerOnly = false): array
    {
        return $this->listMany([$workOrderId], $customerOnly)[$workOrderId] ?? [];
    }

    /**
     * Photos of several work orders in one query.
     *
     * @param  list<string>  $workOrderIds
     * @return array<string, list<array<string, mixed>>>
     */
    public function listMany(array $workOrderIds, bool $customerOnly = false): array
    {
        $out = array_fill_keys($workOrderIds, []);
        if ($workOrderIds === []) {
            return $out;
        }
        $query = WorkOrderPhoto::query()->whereIn('work_order_id', $workOrderIds)->orderBy('created_at')->orderBy('id');
        if ($customerOnly) {
            $query->where('customer_visible', true);
        }
        $rows = $query->get(WorkOrderPhoto::DESCRIPTION);
        $names = [];
        if (! $customerOnly) {
            $ids = array_values(array_unique(array_filter($rows->pluck('uploaded_by')->all(), is_string(...))));
            $names = $ids === [] ? [] : User::query()->whereIn('id', $ids)->pluck('name', 'id')->all();
        }
        foreach ($rows as $photo) {
            $item = self::describe($photo);
            if (! $customerOnly) {
                $item['uploaded_by'] = $photo->uploaded_by === null ? null : ['id' => $photo->uploaded_by, 'name' => is_string($names[$photo->uploaded_by] ?? null) ? $names[$photo->uploaded_by] : ''];
            }
            $out[$photo->work_order_id][] = $item;
        }

        return $out;
    }

    public function count(string $workOrderId): int
    {
        return WorkOrderPhoto::query()->where('work_order_id', $workOrderId)->count();
    }

    /**
     * Number of photos per work order.
     *
     * @param  list<string>  $workOrderIds
     * @return array<string, int>
     */
    public function counts(array $workOrderIds): array
    {
        if ($workOrderIds === []) {
            return [];
        }
        $counts = [];
        foreach (WorkOrderPhoto::query()->whereIn('work_order_id', $workOrderIds)->groupBy('work_order_id')->selectRaw('work_order_id, count(*) as photos')->get() as $row) {
            $workOrderId = $row->getAttribute('work_order_id');
            $photos = $row->getAttribute('photos');
            if (is_string($workOrderId) && is_numeric($photos)) {
                $counts[$workOrderId] = (int) $photos;
            }
        }

        return $counts;
    }

    /**
     * Adds a photo.
     *
     * @param  array{kind?: string|null, caption?: string|null, customer_visible?: bool|null, taken_at?: string|null}  $input
     *
     * @throws WorkOrderRefused
     */
    public function add(WorkOrder $workOrder, string $bytes, ?string $thumbBytes, array $input, ?User $actor): WorkOrderPhoto
    {
        $image = ImageCleaner::clean($bytes);
        if ($image === null) {
            throw WorkOrderRefused::because('invalid_photo');
        }
        // The browser makes the thumbnail; without one the whole photo would be stored twice.
        $thumb = $thumbBytes !== null && strlen($thumbBytes) <= self::MAX_THUMB_BYTES ? ImageCleaner::clean($thumbBytes) : null;
        if ($thumb === null || $thumb['width'] > self::MAX_THUMB_SIDE || $thumb['height'] > self::MAX_THUMB_SIDE) {
            throw WorkOrderRefused::because('invalid_thumb');
        }
        $kind = $input['kind'] ?? null;
        $taken = $input['taken_at'] ?? null;

        return DB::transaction(function () use ($workOrder, $image, $thumb, $kind, $taken, $input, $actor): WorkOrderPhoto {
            // The lock on the work order makes the limit hold for two uploads at the same time.
            WorkOrder::query()->select(['id'])->whereKey($workOrder->id)->lockForUpdate()->first();
            if ($this->count($workOrder->id) >= self::MAX_PER_WORK_ORDER) {
                throw WorkOrderRefused::because('too_many_photos');
            }
            $photo = new WorkOrderPhoto;
            $photo->forceFill([
                'work_order_id' => $workOrder->id,
                'uploaded_by' => $actor?->id,
                'kind' => is_string($kind) && isset(self::KINDS[$kind]) ? $kind : 'oplevering',
                'caption' => mb_substr(trim((string) ($input['caption'] ?? '')), 0, 300),
                'customer_visible' => ($input['customer_visible'] ?? false) === true,
                'mime' => $image['mime'],
                'width' => $image['width'],
                'height' => $image['height'],
                'size_bytes' => strlen($image['bytes']),
                'taken_at' => is_string($taken) && $taken !== '' ? CarbonImmutable::parse($taken) : null,
                'image' => Crypt::encryptString($image['bytes']),
                'thumb' => Crypt::encryptString($thumb['bytes']),
            ])->save();

            return $photo;
        });
    }

    /**
     * Changes kind, caption or whether the customer sees it.
     *
     * @param  array{kind?: string|null, caption?: string|null, customer_visible?: bool|null}  $input
     *
     * @throws WorkOrderRefused
     */
    public function update(string $workOrderId, string $photoId, array $input): WorkOrderPhoto
    {
        $photo = WorkOrderPhoto::query()->where('work_order_id', $workOrderId)->whereKey($photoId)->first(WorkOrderPhoto::DESCRIPTION);
        if ($photo === null) {
            throw WorkOrderRefused::because('photo_not_found');
        }
        $kind = $input['kind'] ?? null;
        if (is_string($kind) && isset(self::KINDS[$kind])) {
            $photo->kind = $kind;
        }
        if (isset($input['caption'])) {
            $photo->caption = mb_substr(trim($input['caption']), 0, 300);
        }
        if (isset($input['customer_visible'])) {
            $photo->customer_visible = $input['customer_visible'];
        }
        $photo->save();

        return $photo;
    }

    /**
     * @throws WorkOrderRefused
     */
    public function remove(string $workOrderId, string $photoId): void
    {
        if (WorkOrderPhoto::query()->where('work_order_id', $workOrderId)->whereKey($photoId)->delete() === 0) {
            throw WorkOrderRefused::because('photo_not_found');
        }
    }

    /**
     * The picture or thumbnail, decrypted; null when the photo is not there (or not of this work order, or the work
     * order is deleted).
     *
     * @return array{bytes: string, mime: string, work_order_id: string, customer_visible: bool}|null
     */
    public function file(string $photoId, bool $thumb, ?string $workOrderId = null): ?array
    {
        $query = WorkOrderPhoto::query()->whereKey($photoId)
            ->whereIn('work_order_id', WorkOrder::query()->select('id')->whereNull('deleted_at'));
        if ($workOrderId !== null) {
            $query->where('work_order_id', $workOrderId);
        }
        $photo = $query->first(['id', 'work_order_id', 'mime', 'customer_visible', $thumb ? 'thumb' : 'image']);
        if ($photo === null) {
            return null;
        }
        $bytes = Crypt::decryptString($thumb ? $photo->thumb : $photo->image);
        $info = @getimagesizefromstring($bytes);

        return [
            'bytes' => $bytes,
            'mime' => $info !== false ? $info['mime'] : $photo->mime,
            'work_order_id' => $photo->work_order_id,
            'customer_visible' => $photo->customer_visible,
        ];
    }

    /**
     * A photo for the API, without bytes. The address of the picture is made by the screen (staff or portal).
     *
     * @return array<string, mixed>
     */
    public static function describe(WorkOrderPhoto $photo): array
    {
        return [
            'id' => $photo->id,
            'work_order_id' => $photo->work_order_id,
            'kind' => $photo->kind,
            'caption' => $photo->caption,
            'customer_visible' => $photo->customer_visible,
            'mime' => $photo->mime,
            'width' => $photo->width,
            'height' => $photo->height,
            'size_bytes' => $photo->size_bytes,
            'taken_at' => $photo->taken_at?->toIso8601String(),
            'created_at' => $photo->created_at?->toIso8601String(),
        ];
    }
}
