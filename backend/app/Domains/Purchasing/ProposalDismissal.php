<?php

namespace App\Domains\Purchasing;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An article taken out of the automatic purchase proposals.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $article_id
 * @property CarbonImmutable $dismissed_at
 */
final class ProposalDismissal extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'purchase_proposal_dismissals';

    /** @var list<string> */
    protected $fillable = ['article_id', 'dismissed_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['dismissed_at' => 'immutable_datetime'];
    }
}
