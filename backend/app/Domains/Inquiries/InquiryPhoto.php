<?php

namespace App\Domains\Inquiries;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * The photo of an aanvraag (ADR 0191), as the visitor sent it. `image` holds the encrypted bytes: read it only when the
 * photo itself is served.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $inquiry_id
 * @property string $mime
 * @property int $size_bytes
 * @property string $image
 */
final class InquiryPhoto extends Model
{
    use BelongsToTenant, HasUuids;

    /** Equal to what the form of the site takes. */
    public const int MAX_BYTES = 10_485_760;

    /** @var array<string, string> What a phone or computer makes, with the extension for a download. */
    public const array TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'image/heic' => 'heic'];

    /** The brands in the head of a HEIC or HEIF file. */
    private const array HEIC_BRANDS = ['heic', 'heix', 'hevc', 'heim', 'heis', 'mif1', 'msf1'];

    /** @var list<string> */
    protected $fillable = [];

    /** The type by the content, never by what the sender says; null when it is no photo we keep. */
    public static function typeOf(string $bytes): ?string
    {
        if (strlen($bytes) > self::MAX_BYTES) {
            return null;
        }
        if (substr($bytes, 4, 4) === 'ftyp' && in_array(substr($bytes, 8, 4), self::HEIC_BRANDS, true)) {
            return 'image/heic';
        }
        $info = @getimagesizefromstring($bytes);

        return $info !== false && isset(self::TYPES[$info['mime']]) ? $info['mime'] : null;
    }

    public function bytes(): string
    {
        return Crypt::decryptString($this->image);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
