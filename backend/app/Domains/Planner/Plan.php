<?php

namespace App\Domains\Planner;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An irrigation plan of the Beregeningsplanner (ADR 0075). `data` is the drawing (areas, elements, sprinklers, zones,
 * settings, meta); the background image is apart in `background` and never in COLUMNS.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $owner_id
 * @property string|null $customer_id
 * @property string $title
 * @property string $customer_name
 * @property string $address
 * @property array<string, mixed> $data
 * @property string|null $background JSON text, see PlanBackground
 * @property int $revision number of the drawing, one higher on every changed save (TAK-0384)
 * @property string $review_status
 * @property string $review_question
 * @property CarbonImmutable|null $review_requested_at
 * @property string|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string $submitted_via
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Plan extends Model
{
    use BelongsToTenant, HasUuids;

    public const string CONCEPT = 'concept';

    public const string IN_REVIEW = 'ter_controle';

    public const string APPROVED = 'goedgekeurd';

    /** Defaults of the table, also on a model that was just created (strict mode reads them). */
    protected $attributes = ['customer_name' => '', 'address' => '', 'revision' => 1, 'review_status' => self::CONCEPT, 'review_question' => '', 'submitted_via' => ''];

    /** Everything a reader needs, without the background image. */
    public const array COLUMNS = [
        'id', 'tenant_id', 'owner_id', 'customer_id', 'title', 'customer_name', 'address', 'data', 'revision', 'review_status',
        'review_question', 'review_requested_at', 'reviewed_by', 'reviewed_at', 'submitted_via', 'archived_at', 'deleted_at', 'created_at', 'updated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data' => 'array',
            'revision' => 'integer',
            'review_requested_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
