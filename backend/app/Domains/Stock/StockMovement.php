<?php

namespace App\Domains\Stock;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One line in the stock log (append-only): kind, change, balance after it, source and who.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $article_id
 * @property string $kind
 * @property string $quantity
 * @property string $balance
 * @property string $source
 * @property string $note
 * @property string|null $work_order_id
 * @property string|null $user_id
 * @property string $user_name
 * @property CarbonImmutable $created_at
 */
final class StockMovement extends Model
{
    use BelongsToTenant, HasUuids;

    public const string RECEIPT = 'ontvangst';

    public const string ISSUE = 'afboeking';

    public const string RETURN = 'retour';

    public const string CORRECTION = 'correctie';

    public const string COUNT = 'telling';

    /** A composed product is made from its parts, or taken apart again (Melding: TAK-0373). */
    public const string ASSEMBLY = 'samenstellen';

    /** Source of a correction by a picker ("Voorraad klopte niet"), with the order number behind it. */
    public const string PICKER_SOURCE = 'bestelling:';

    /** Kinds a user books by hand on the stock screen. */
    public const array MANUAL = [self::RECEIPT, self::CORRECTION, self::COUNT];

    public const array KINDS = [self::RECEIPT, self::ISSUE, self::RETURN, self::CORRECTION, self::COUNT, self::ASSEMBLY];

    public const null UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['article_id', 'kind', 'quantity', 'balance', 'source', 'note', 'work_order_id', 'user_id', 'user_name', 'created_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /** The source as people read it: without the key that keeps a repeated booking from counting twice. */
    public function shownSource(): string
    {
        return (string) preg_replace('/^(handmatig|bulk-boeken):.+$/', '$1', $this->source);
    }
}
