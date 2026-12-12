<?php

namespace App\Domains\Planner\Recognition;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A stored AI recognition of a drawing, or the colour counts of an approved plan (ADR 0078).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $user_id
 * @property string $source
 * @property string $image_hash
 * @property string|null $plan_id
 * @property string $model
 * @property string $version
 * @property array<string, mixed>|null $result
 * @property array<string, mixed>|null $samples
 * @property string|null $corpus_image
 * @property int|null $corpus_width
 * @property int|null $corpus_height
 * @property array<string, mixed>|null $corpus_final
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class PlanRecognition extends Model
{
    use BelongsToTenant, HasUuids;

    protected $attributes = ['image_hash' => '', 'model' => '', 'version' => ''];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'result' => 'array',
            'samples' => 'array',
            'corpus_final' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
