<?php

namespace App\Domains\Invoices\Visma;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A debtor that is a customer in Visma (ADR 0051): customer number in Visma = debtor number.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $debtor_id
 * @property string $visma_customer_id
 */
final class VismaCustomer extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = ['debtor_id', 'visma_customer_id'];
}
