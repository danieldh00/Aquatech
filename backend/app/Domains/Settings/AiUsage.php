<?php

namespace App\Domains\Settings;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One request to the AI service with its tokens and cost (Beheer > Systeem > AI-kosten). Append-only.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $user_id
 * @property string $feature
 * @property string $model
 * @property int $input_tokens
 * @property int $output_tokens
 * @property int $cache_read_tokens
 * @property int $cache_write_tokens
 * @property int $cost_usd_micro
 * @property int $cost_eur_micro
 * @property CarbonImmutable $created_at
 */
final class AiUsage extends Model
{
    use BelongsToTenant, HasUuids;

    public const array FEATURES = [
        'plan_analyse' => 'Plan herkennen',
        'inkoop_inlezen' => 'Inkoopdocument inlezen',
        'kenmerken_pdf' => 'Specificaties uit PDF of foto',
        'pompcurve_pdf' => 'Pompcurve uit PDF',
        'varianten_pdf' => 'Varianten uit PDF',
        'kenmerken_zoeken' => 'Kenmerken opzoeken op internet',
        'past_bij_zoeken' => 'Past bij opzoeken op internet',
        'zoekwoorden_voorstel' => 'Zoekwoorden en metabeschrijving voorstellen',
        'website_voorstel' => 'Voorstel voor de website',
    ];

    public $timestamps = false;

    protected $table = 'ai_usage';

    /** @var list<string> */
    protected $fillable = ['user_id', 'feature', 'model', 'input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens', 'cost_usd_micro', 'cost_eur_micro', 'created_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}
