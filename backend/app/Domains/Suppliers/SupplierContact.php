<?php

namespace App\Domains\Suppliers;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A contact person at a supplier.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $supplier_id
 * @property string $name
 * @property string $role
 * @property string $email
 * @property string $phone Direct line.
 * @property string $mobile
 * @property int $sort
 */
final class SupplierContact extends Model
{
    use BelongsToTenant, HasUuids;

    /** Roles a contact person can have, with their Dutch label. */
    public const array ROLES = ['inkoop' => 'Inkoop', 'verkoop' => 'Verkoop', 'administratie' => 'Administratie', 'logistiek' => 'Logistiek', 'overig' => 'Overig'];

    /** @var list<string> */
    protected $fillable = ['name', 'role', 'email', 'phone', 'mobile', 'sort'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }
}
