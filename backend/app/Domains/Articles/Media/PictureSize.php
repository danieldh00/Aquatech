<?php

namespace App\Domains\Articles\Media;

/**
 * The smaller versions of the picture of an article that the browser makes for the webshop. The value is the column in
 * article_images and the name of the upload field.
 */
enum PictureSize: string
{
    /** For the product cards. */
    case Small = 'thumb';

    /** For the product page, sharp on a phone and on a screen with double pixels (Melding: TAK-0594). */
    case Medium = 'medium';

    /** The most pixels on the long side. */
    public function maxSide(): int
    {
        return match ($this) {
            self::Small => 480,
            self::Medium => 1100,
        };
    }

    /** The most bytes. */
    public function maxBytes(): int
    {
        return match ($this) {
            self::Small => 102_400,
            self::Medium => 307_200,
        };
    }

    /** What stands behind the hash of the picture in this size. */
    public function hashSuffix(): string
    {
        return match ($this) {
            self::Small => '-klein',
            self::Medium => '-middel',
        };
    }
}
