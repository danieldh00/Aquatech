<?php

namespace App\Domains\Webshop\Terms;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The texts a customer agreed to at the checkout (ADR 0173, Melding: TAK-0372): the terms, shipping and returns,
 * withdrawal and privacy, as they were shown. Written once and never changed; an order points to its version.
 *
 * @property string $id
 * @property int $number
 * @property string $hash
 * @property list<array{slug: string, title: string, html: string}> $texts
 * @property CarbonImmutable $created_at
 */
final class ShopTermsVersion extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'shop_terms_versions';

    /** @var array<string, string> */
    protected $casts = ['number' => 'integer', 'texts' => 'array', 'created_at' => 'immutable_datetime'];
}
