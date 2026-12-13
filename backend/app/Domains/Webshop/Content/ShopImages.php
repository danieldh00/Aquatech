<?php

namespace App\Domains\Webshop\Content;

use App\Domains\Articles\Media\ImageCleaner;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The pictures uploaded for the webshop content (ADR 0138): checked on their content (JPEG, PNG or WebP, metadata
 * removed), at most 4 MB and 8000 pixels, at most 100 per organisation, stored encrypted with the app key.
 */
final class ShopImages
{
    public const int MAX_IMAGES = 100;

    public const int MAX_BYTES = 4 * 1024 * 1024;

    public const int MAX_SIDE = 8000;

    public function __construct(private readonly ShopContent $content) {}

    /**
     * Every picture, newest first, without the picture itself.
     *
     * @return list<array{id: string, name: string, mime: string, width: int, height: int, size: int, created_at: string|null}>
     */
    public function list(): array
    {
        return array_values(ShopImage::query()->orderByDesc('created_at')->orderBy('id')->get(ShopImage::DESCRIPTION)
            ->map(static fn (ShopImage $image): array => self::describe($image))->all());
    }

    /**
     * Checks and stores a picture.
     *
     * @return array{id: string, name: string, mime: string, width: int, height: int, size: int, created_at: string|null}
     *
     * @throws ContentRefused
     */
    public function add(string $bytes, string $name, ?string $userId): array
    {
        if ($bytes === '') {
            throw ContentRefused::because('invalid_image', 'Dit is geen geldige afbeelding.');
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            throw ContentRefused::because('too_large');
        }
        $image = ImageCleaner::clean($bytes, self::MAX_BYTES, self::MAX_SIDE);
        if ($image === null) {
            throw ContentRefused::because('invalid_image');
        }
        $name = ContentSanitizer::text((string) preg_replace('/^.*[\\\\\/]/', '', $name), 80);

        return DB::transaction(function () use ($image, $name, $userId): array {
            // Two uploads at the same time must not pass the limit together; other organisations do not wait.
            $this->content->lock('images');
            if (ShopImage::query()->count() >= self::MAX_IMAGES) {
                throw ContentRefused::because('too_many_images');
            }
            $row = new ShopImage;
            $row->forceFill([
                'name' => $name === '' ? 'afbeelding' : $name,
                'mime' => $image['mime'], 'width' => $image['width'], 'height' => $image['height'],
                'size_bytes' => strlen($image['bytes']), 'data' => Crypt::encryptString($image['bytes']), 'created_by' => $userId,
            ])->save();

            return self::describe($row);
        });
    }

    /**
     * The picture, decrypted; null when it is not there or cannot be opened.
     *
     * @return array{bytes: string, mime: string}|null
     */
    public function file(string $id): ?array
    {
        $row = ShopImage::query()->whereKey($id)->first(['id', 'mime', 'data']);
        if ($row === null) {
            return null;
        }
        try {
            return ['bytes' => Crypt::decryptString($row->data), 'mime' => $row->mime];
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Deletes a picture that is used nowhere any more.
     *
     * @throws ContentRefused
     */
    public function remove(string $id): void
    {
        DB::transaction(function () use ($id): void {
            // Under the content lock no part can start to use the picture between the check and the delete.
            $this->content->lock('content');
            $row = ShopImage::query()->whereKey($id)->lockForUpdate()->first(['id']);
            if ($row === null) {
                throw ContentRefused::because('not_found', 'Afbeelding niet gevonden.');
            }
            if ($this->content->usesImage($id)) {
                throw ContentRefused::because('in_use');
            }
            $row->delete();
        });
    }

    /**
     * @return array{id: string, name: string, mime: string, width: int, height: int, size: int, created_at: string|null}
     */
    private static function describe(ShopImage $image): array
    {
        return [
            'id' => $image->id, 'name' => $image->name, 'mime' => $image->mime, 'width' => $image->width, 'height' => $image->height,
            'size' => $image->size_bytes, 'created_at' => $image->created_at?->utc()->toIso8601String(),
        ];
    }
}
