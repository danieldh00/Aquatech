<?php

namespace App\Domains\Purchasing;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One line in the logbook of a purchase order or supplier (Melding: TAK-0036): a conversation (WhatsApp, pasted text or
 * typed by hand), a status button, a change of dates or a photo. `changes` lists the dates it changed, with the old value, so the
 * logbook keeps showing "was 12-12".
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $supplier_id
 * @property string|null $purchase_order_id
 * @property string $kind
 * @property string $topic
 * @property string $channel
 * @property string $body
 * @property list<array{field: string, from: string|null, to: string|null}> $changes
 * @property CarbonImmutable $occurred_at
 * @property string|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class PurchaseOrderEvent extends Model
{
    use BelongsToTenant, HasUuids;

    /** A conversation with the supplier: a new date, an agreement, a price or a remark. */
    public const string CONVERSATION = 'gesprek';

    /** A status button on the order (Bevestigd, Gereed, Verzonden). */
    public const string STATUS = 'status';

    /** Dates changed by hand. */
    public const string DATES = 'datums';

    /** A photo of the packing slip, the CMR or damage; `topic` holds which, `body` the caption. */
    public const string PHOTO = 'foto';

    public const array KINDS = [self::CONVERSATION, self::STATUS, self::DATES, self::PHOTO];

    /** What a conversation is about, with its Dutch label. */
    public const array TOPICS = ['nieuwe_datum' => 'Nieuwe datum', 'afspraak' => 'Afspraak', 'prijs' => 'Prijs', 'opmerking' => 'Opmerking'];

    /** Where a conversation came from: shared from WhatsApp, pasted, or typed. */
    public const array CHANNELS = ['whatsapp', 'plakken', 'handmatig'];

    /** @var list<string> */
    protected $fillable = ['supplier_id', 'purchase_order_id', 'kind', 'topic', 'channel', 'body', 'changes', 'occurred_at', 'created_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'occurred_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
