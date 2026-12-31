<?php

namespace App\Domains\Inquiries;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One mail in the conversation of an aanvraag (ADR 0193): from the customer (`in`) or a reply from us (`uit`). The form
 * itself is not one of them: that is the aanvraag. The text of a mail that came in is what the sender wrote: show it as
 * text, never as HTML.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $inquiry_id
 * @property string $direction
 * @property string|null $user_id who replied
 * @property string $name
 * @property string $email
 * @property string $subject
 * @property string $body
 * @property string $status
 * @property string|null $error
 * @property bool $automatic an out-of-office answer or a mail that could not be delivered
 * @property string|null $graph_id
 * @property string|null $conversation_id
 * @property string|null $message_key
 * @property CarbonImmutable $sent_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Inquiry $inquiry
 */
final class InquiryMessage extends Model
{
    use BelongsToTenant, HasUuids;

    public const string IN = 'in';

    public const string OUT = 'uit';

    public const string RECEIVED = 'ontvangen';

    public const string WAITING = 'wacht';

    public const string SENT = 'verzonden';

    public const string FAILED = 'mislukt';

    /** @var list<string> */
    protected $fillable = [];

    /** @return BelongsTo<Inquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    /** @return HasMany<InquiryFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(InquiryFile::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['automatic' => 'boolean', 'sent_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
