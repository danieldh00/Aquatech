<?php

namespace App\Domains\Purchasing;

use App\Domains\Articles\Media\ImageCleaner;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Photos of a purchase order (Melding: TAK-0036): the packing slip, the CMR and damage, made on the phone at the receipt
 * or on the order. The browser shrinks the picture and makes a thumbnail; the server checks both on their content,
 * strips the metadata (place, camera) and keeps the bytes encrypted. Every photo writes a line in the logbook of the
 * order, so it shows between the conversations and status changes.
 */
final class PurchaseOrderPhotos
{
    /** What a photo shows, with its Dutch label (the check constraint of the table has the same list). */
    public const array KINDS = ['pakbon' => 'Pakbon', 'cmr' => 'CMR', 'schade' => 'Schade'];

    public const int MAX_PER_ORDER = 50;

    public const int MAX_THUMB_BYTES = 300_000;

    public const int MAX_THUMB_SIDE = 1024;

    /**
     * Photos of an order, newest first, without bytes.
     *
     * @return list<array<string, mixed>>
     */
    public function list(PurchaseOrder $order): array
    {
        $rows = PurchaseOrderPhoto::query()->where('purchase_order_id', $order->id)
            ->orderByDesc('created_at')->orderByDesc('id')->get(PurchaseOrderPhoto::DESCRIPTION);
        $ids = array_values(array_unique(array_filter($rows->pluck('uploaded_by')->all(), is_string(...))));
        /** @var array<string, string> $names */
        $names = $ids === [] ? [] : User::query()->whereIn('id', $ids)->pluck('name', 'id')->all();

        return array_values($rows->map(fn (PurchaseOrderPhoto $photo): array => self::describe($photo, $photo->uploaded_by === null ? '' : ($names[$photo->uploaded_by] ?? '')))->all());
    }

    /**
     * Adds a photo with its line in the logbook. The kind is one of KINDS; the caption is free text (what is damaged).
     *
     * @throws ValidationException when a file is not a valid picture
     * @throws PurchasingConflict when the order has the maximum number of photos
     */
    public function add(PurchaseOrder $order, string $bytes, ?string $thumbBytes, string $kind, string $caption, ?User $actor): PurchaseOrderPhoto
    {
        $image = ImageCleaner::clean($bytes);
        if ($image === null) {
            throw ValidationException::withMessages(['photo' => PurchasingText::get('photos.invalid')]);
        }
        // The browser makes the thumbnail; without one the whole photo would be sent for every logbook line.
        $thumb = $thumbBytes !== null && strlen($thumbBytes) <= self::MAX_THUMB_BYTES ? ImageCleaner::clean($thumbBytes) : null;
        if ($thumb === null || $thumb['width'] > self::MAX_THUMB_SIDE || $thumb['height'] > self::MAX_THUMB_SIDE) {
            throw ValidationException::withMessages(['thumb' => PurchasingText::get('photos.invalid_thumb')]);
        }
        $kind = isset(self::KINDS[$kind]) ? $kind : 'pakbon';
        $caption = mb_substr(trim($caption), 0, 300);

        return DB::transaction(function () use ($order, $image, $thumb, $kind, $caption, $actor): PurchaseOrderPhoto {
            // The lock on the order makes the limit hold for two uploads at the same time.
            $locked = PurchaseOrder::query()->select(['id', 'supplier_id'])->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (PurchaseOrderPhoto::query()->where('purchase_order_id', $order->id)->count() >= self::MAX_PER_ORDER) {
                throw new PurchasingConflict('too_many_photos', PurchasingText::get('photos.too_many', ['max' => self::MAX_PER_ORDER]));
            }
            $event = PurchaseOrderEvent::query()->create([
                'supplier_id' => $locked->supplier_id,
                'purchase_order_id' => $order->id,
                'kind' => PurchaseOrderEvent::PHOTO,
                'topic' => $kind,
                'channel' => '',
                'body' => $caption,
                'changes' => [],
                'occurred_at' => CarbonImmutable::now(),
                'created_by' => $actor?->id,
            ]);
            $photo = new PurchaseOrderPhoto;
            $photo->forceFill([
                'purchase_order_id' => $order->id,
                'event_id' => $event->id,
                'uploaded_by' => $actor?->id,
                'kind' => $kind,
                'caption' => $caption,
                'mime' => $image['mime'],
                'width' => $image['width'],
                'height' => $image['height'],
                'size_bytes' => strlen($image['bytes']),
                'image' => Crypt::encryptString($image['bytes']),
                'thumb' => Crypt::encryptString($thumb['bytes']),
            ])->save();

            return $photo;
        });
    }

    /**
     * The picture or thumbnail of a photo of this order, decrypted; null when it is not there.
     *
     * @return array{bytes: string, mime: string}|null
     */
    public function file(PurchaseOrder $order, string $photoId, bool $thumb): ?array
    {
        $photo = PurchaseOrderPhoto::query()->where('purchase_order_id', $order->id)->whereKey($photoId)
            ->first(['id', 'mime', $thumb ? 'thumb' : 'image']);
        if ($photo === null) {
            return null;
        }
        $bytes = Crypt::decryptString($thumb ? $photo->thumb : $photo->image);
        $info = @getimagesizefromstring($bytes);

        return ['bytes' => $bytes, 'mime' => $info !== false ? $info['mime'] : $photo->mime];
    }

    /**
     * A photo for the API, without bytes.
     *
     * @return array<string, mixed>
     */
    public static function describe(PurchaseOrderPhoto $photo, string $by): array
    {
        return [
            'id' => $photo->id,
            'kind' => $photo->kind,
            'caption' => $photo->caption,
            'width' => $photo->width,
            'height' => $photo->height,
            'created_at' => $photo->created_at?->toIso8601String(),
            'by' => $by,
        ];
    }
}
