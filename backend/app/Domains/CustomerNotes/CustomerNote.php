<?php

namespace App\Domains\CustomerNotes;

use App\Domains\Klanten\Customer;
use App\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An internal note about a customer, written in the mobile app (Melding: TAK-0343), optionally for a colleague who
 * handles it. Never visible to the customer.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $customer_id
 * @property string|null $author_id
 * @property string $kind
 * @property string $body
 * @property string|null $for_user_id
 * @property string $status
 * @property CarbonImmutable|null $handled_at
 * @property string|null $handled_by_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Customer $customer
 * @property-read User|null $author
 * @property-read User|null $forUser
 * @property-read User|null $handledBy
 */
final class CustomerNote extends Model
{
    use BelongsToTenant, HasUuids;

    public const string NEW = 'nieuw';

    public const string HANDLED = 'afgehandeld';

    /** @var array<string, string> kind => label */
    public const array KINDS = ['gesprek' => 'Gesprek', 'afspraak' => 'Afspraak', 'klacht' => 'Klacht', 'overig' => 'Overig'];

    /** @var list<string> */
    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['handled_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** @return BelongsTo<User, $this> */
    public function forUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'for_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by_id');
    }
}
