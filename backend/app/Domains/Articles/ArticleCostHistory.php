<?php

namespace App\Domains\Articles;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One change of the purchase price of an article (Melding: TAK-0118): the old and the new price and the source
 * (`artikel` = article form, `ontvangst`, `prijslijst`, `bulk`, ...). Written in the transaction of the change.
 *
 * @property string $id
 * @property string $article_id
 * @property int|null $old_cost_price_cents
 * @property int $cost_price_cents
 * @property string $source
 * @property string|null $created_by
 */
final class ArticleCostHistory extends Model
{
    use BelongsToTenant, HasUuids;

    /** Sources whose price is already in the supplier price history; not logged twice. */
    private const array COVERED = ['handmatig', 'prijslijst'];

    protected $table = 'article_cost_history';

    protected $fillable = ['article_id', 'old_cost_price_cents', 'cost_price_cents', 'source', 'created_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['old_cost_price_cents' => 'integer', 'cost_price_cents' => 'integer'];
    }

    /**
     * Notes a change of the purchase price; nothing is written when the price stays the same. Call inside the
     * transaction that changes the price.
     */
    public static function note(string $articleId, ?int $old, ?int $new, string $source, ?string $actorId): void
    {
        if ($new === null || $old === $new || in_array($source, self::COVERED, true)) {
            return;
        }
        self::query()->create(['article_id' => $articleId, 'old_cost_price_cents' => $old, 'cost_price_cents' => $new, 'source' => mb_substr($source, 0, 40), 'created_by' => $actorId]);
    }
}
