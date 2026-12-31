<?php

namespace App\Domains\Inquiries;

use App\Domains\Klanten\Customer;
use App\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An aanvraag (ADR 0191): what a visitor asked through the contact form of a site. `note` is internal and never goes to
 * the visitor. The e-mail address is what the visitor typed; nobody checked that it is theirs.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $site
 * @property int $sequence
 * @property string $kind
 * @property string $name
 * @property string $email
 * @property string $phone
 * @property string $reference
 * @property string $message
 * @property string $status
 * @property string|null $customer_id
 * @property string|null $assigned_to
 * @property string $note
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Customer|null $customer
 * @property-read User|null $assignee
 */
final class Inquiry extends Model
{
    use BelongsToTenant, HasUuids;

    public const string SHOP = 'aquatechshop';

    public const string SERVICE = 'aquatechservice';

    /** @var array<string, array{label: string, prefix: string}> The sites an aanvraag comes from; the prefix starts its number. */
    public const array SITES = [
        self::SHOP => ['label' => 'Aquatechshop', 'prefix' => 'SH-'],
        self::SERVICE => ['label' => 'Aquatechservice', 'prefix' => 'AS-'],
    ];

    /** @var array<string, string> What it is about; the visitor picks one. */
    public const array KINDS = [
        'bestelling' => 'Vraag over een bestelling',
        'product' => 'Vraag over een product',
        'advies' => 'Advies voor een project',
        'retour' => 'Retour of klacht',
        'anders' => 'Iets anders',
    ];

    public const string NEW = 'nieuw';

    public const string CLOSED = 'afgehandeld';

    /** @var array<string, string> */
    public const array STATUSES = [
        self::NEW => 'Nieuw', 'in_behandeling' => 'In behandeling', 'wacht_op_klant' => 'Wacht op klant', self::CLOSED => 'Afgehandeld',
    ];

    /** @var list<string> Statuses in which the visitor waits for us: the number in the menu. */
    public const array TO_ANSWER = [self::NEW, 'in_behandeling'];

    /** @var list<string> */
    protected $fillable = [];

    public function number(): string
    {
        return (self::SITES[$this->site]['prefix'] ?? '').$this->sequence;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sequence' => 'integer', 'closed_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
