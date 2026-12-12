<?php

namespace App\Domains\Planner\Drawing;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Who submitted a drawing without an account, and the question (ADR 0078). Removed with the plan.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $plan_id
 * @property string $name
 * @property string $email
 * @property string $phone
 * @property string $address
 * @property string $question
 * @property CarbonImmutable $consent_at
 */
final class DrawingContact extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'plan_drawing_contacts';

    protected $attributes = ['phone' => '', 'address' => '', 'question' => ''];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['consent_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
