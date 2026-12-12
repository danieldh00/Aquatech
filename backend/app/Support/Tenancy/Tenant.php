<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The organisation that owns the data. There is exactly one row (ADR 0011); the table exists so every
 * domain table can carry tenant_id and a later move to several organisations needs no schema rewrite.
 *
 * @property string $id
 * @property string $name
 */
final class Tenant extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = ['name'];
}
