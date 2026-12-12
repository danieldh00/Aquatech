<?php

namespace App\Domains\ServiceRequests;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A melding of a customer (ADR 0090): a fault, maintenance or a question, answered by staff or turned into a work order.
 * `note` is internal and never goes to the customer.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $number
 * @property string|null $customer_id
 * @property string $customer_name
 * @property string $kind
 * @property bool $urgent
 * @property string $subject
 * @property string $description
 * @property string $address
 * @property string $phone
 * @property string $email
 * @property string $preferred
 * @property string|null $installation_id
 * @property string $status
 * @property string $reply
 * @property string $note
 * @property string|null $handled_by
 * @property string $handled_by_name
 * @property string|null $work_order_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class ServiceRequest extends Model
{
    use BelongsToTenant, HasUuids;

    /** Fault, maintenance or a question, with the label the screens show. */
    public const array KINDS = ['storing' => 'Storing', 'onderhoud' => 'Onderhoud', 'overig' => 'Vraag of verzoek'];

    public const array STATUSES = [
        'nieuw' => 'Nieuw', 'in_behandeling' => 'In behandeling', 'ingepland' => 'Werkorder gemaakt',
        'afgehandeld' => 'Afgehandeld', 'afgewezen' => 'Afgewezen', 'ingetrokken' => 'Ingetrokken door klant',
    ];

    /** Statuses in which the melding still runs: the customer can add photos or withdraw it. */
    public const array OPEN = ['nieuw', 'in_behandeling'];

    /** What staff choose themselves; `ingepland` follows from making the work order. */
    public const array STAFF_STATUSES = ['nieuw', 'in_behandeling', 'afgehandeld', 'afgewezen'];

    public const array COLUMNS = [
        'id', 'number', 'customer_id', 'customer_name', 'kind', 'urgent', 'subject', 'description', 'address', 'phone', 'email', 'preferred',
        'installation_id', 'status', 'reply', 'note', 'handled_by', 'handled_by_name', 'work_order_id', 'created_at', 'updated_at',
    ];

    /** @var list<string> */
    protected $fillable = [];

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'urgent' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
