<?php

namespace App\Domains\Inquiries;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * A file that came along with a mail (ADR 0193). `content` holds the encrypted bytes: read it only when the file itself
 * is served, and serve it only as a download, whatever its name says.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $inquiry_message_id
 * @property string $name
 * @property int $size_bytes
 * @property string $content
 */
final class InquiryFile extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = [];

    public function bytes(): string
    {
        return Crypt::decryptString($this->content);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
