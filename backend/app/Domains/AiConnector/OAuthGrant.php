<?php

namespace App\Domains\AiConnector;

use App\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A consent of the AI connection: which user gave which AI app which scopes. Holds the hashes of the current code
 * and tokens, never the values themselves.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $user_id
 * @property string $client_id_hash
 * @property string $client_name
 * @property string $redirect_uri
 * @property list<string> $scopes
 * @property string $resource
 * @property string $fingerprint
 * @property string $code_hash
 * @property string $code_challenge
 * @property CarbonImmutable $code_expires_at
 * @property CarbonImmutable|null $code_used_at
 * @property string|null $access_hash
 * @property CarbonImmutable|null $access_expires_at
 * @property string|null $refresh_hash
 * @property CarbonImmutable|null $refresh_expires_at
 * @property string|null $previous_refresh_hash
 * @property CarbonImmutable|null $rotated_at
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable|null $imported_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $user
 */
final class OAuthGrant extends Model
{
    use BelongsToTenant, HasUuids, MassPrunable;

    protected $table = 'oauth_grants';

    /** The columns the token and access checks read (no SELECT *). */
    public const array COLUMNS = [
        'id', 'tenant_id', 'user_id', 'client_id_hash', 'client_name', 'redirect_uri', 'scopes', 'resource', 'fingerprint',
        'code_challenge', 'code_expires_at', 'code_used_at', 'access_expires_at', 'refresh_expires_at', 'rotated_at',
        'last_used_at', 'expires_at', 'revoked_at', 'imported_at',
    ];

    /** How long an ended (revoked or expired) consent stays visible before pruning removes it. */
    private const int KEEP_ENDED_DAYS = 7;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'code_expires_at' => 'immutable_datetime',
            'code_used_at' => 'immutable_datetime',
            'access_expires_at' => 'immutable_datetime',
            'refresh_expires_at' => 'immutable_datetime',
            'rotated_at' => 'immutable_datetime',
            'last_used_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'imported_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Not revoked and within its maximum lifetime. */
    public function isAlive(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }

    /** Taken over from the old application and not yet bound to the password the user set after the switch-over. */
    public function awaitsPassword(): bool
    {
        return $this->imported_at !== null && $this->fingerprint === '';
    }

    /** The moment the connection ends without further use: the earlier of the refresh token and the consent. */
    public function validUntil(): CarbonImmutable
    {
        $refresh = $this->refresh_expires_at;

        return $refresh !== null && $refresh->lessThan($this->expires_at) ? $refresh : $this->expires_at;
    }

    /**
     * Connections that are in use: the code was exchanged, not revoked and not expired.
     *
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $now = now();

        $query->whereNotNull('code_used_at')->whereNull('revoked_at')
            ->where('expires_at', '>', $now)->where('refresh_expires_at', '>', $now);
    }

    /**
     * Ended consents a week after the end, and codes that were never exchanged (`php artisan model:prune`).
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        $ended = now()->subDays(self::KEEP_ENDED_DAYS);

        return self::query()->where(static function (Builder $query) use ($ended): void {
            $query->where('expires_at', '<', $ended)
                ->orWhere('refresh_expires_at', '<', $ended)
                ->orWhere('revoked_at', '<', $ended)
                ->orWhere(static fn (Builder $code) => $code->whereNull('code_used_at')->where('code_expires_at', '<', $ended));
        });
    }
}
