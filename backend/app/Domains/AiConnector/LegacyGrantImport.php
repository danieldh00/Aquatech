<?php

namespace App\Domains\AiConnector;

use App\Models\User;
use App\Support\Legacy\LegacySchema;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;

/**
 * Takes the consents of the AI connection over from the old application (ADR 0065), so a connected AI app (Claude)
 * keeps working after the switch-over without connecting again. Only the hashes move: the old application never stored
 * a token itself, and the hashes do not depend on the organisation id. The user is found on e-mail address; the
 * fingerprint stays empty until the user's first use after setting a password here (GrantUser).
 *
 * Idempotent: a consent that is here already (same id) is skipped. A consent whose user does not exist here yet is
 * counted as `grants_waiting` and tried again at the next start.
 */
final class LegacyGrantImport
{
    private const array COLUMNS = [
        'id', 'user_id', 'client_id_hash', 'client_name', 'redirect_uri', 'scope', 'resource', 'code_hash',
        'code_challenge', 'code_expires_at', 'code_used_at', 'access_hash', 'access_expires_at', 'refresh_hash',
        'refresh_expires_at', 'previous_refresh_hash', 'rotated_at', 'created_at', 'last_used_at', 'expires_at',
    ];

    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * @return array{grants_imported: int, grants_existing: int, grants_waiting: int, grants_ended: int}
     */
    public function run(LegacySchema $legacy, string $legacyTenantId, bool $dryRun = false): array
    {
        $counts = ['grants_imported' => 0, 'grants_existing' => 0, 'grants_waiting' => 0, 'grants_ended' => 0];
        $now = CarbonImmutable::now();
        // Only consents in use: exchanged, not revoked and still able to refresh.
        $rows = $legacy->table('oauth_grants')->select(self::COLUMNS)
            ->where('tenant_id', $legacyTenantId)->whereNull('revoked_at')->whereNotNull('refresh_hash')
            ->where('refresh_expires_at', '>', $now)->where('expires_at', '>', $now)
            ->orderBy('created_at')->orderBy('id')->get();
        $counts['grants_ended'] = $legacy->table('oauth_grants')->where('tenant_id', $legacyTenantId)->count() - $rows->count();
        $emails = [];
        foreach ($legacy->table('users')->select(['id', 'email'])->whereIn('id', $rows->pluck('user_id')->unique()->values()->all())->get() as $user) {
            $emails[self::text($user->id)] = mb_strtolower(trim(self::text($user->email)));
        }
        $existing = OAuthGrant::query()->whereIn('id', $rows->pluck('id')->all())->pluck('id')->flip()->all();

        foreach ($rows as $row) {
            $id = self::text($row->id);
            if (isset($existing[$id])) {
                $counts['grants_existing']++;

                continue;
            }
            $email = $emails[self::text($row->user_id)] ?? '';
            $userId = $email === '' ? null : User::query()->whereRaw('lower(email) = ?', [$email])->value('id');
            if (! is_string($userId)) {
                $counts['grants_waiting']++;

                continue;
            }
            $grant = new OAuthGrant;
            $grant->forceFill([
                'id' => $id,
                'tenant_id' => $this->tenancy->id(),
                'user_id' => $userId,
                'client_id_hash' => self::text($row->client_id_hash),
                'client_name' => mb_substr(self::text($row->client_name), 0, 100),
                'redirect_uri' => mb_substr(self::text($row->redirect_uri), 0, 300),
                'scopes' => Scopes::parse(self::text($row->scope)) ?? [],
                'resource' => mb_substr(self::text($row->resource), 0, 300),
                'fingerprint' => '',
                // Never exchanged again; a value that cannot match keeps the unique index happy.
                'code_hash' => is_string($row->code_hash) ? $row->code_hash : hash('sha256', 'oude-app:'.$id),
                'code_challenge' => substr(self::text($row->code_challenge), 0, 43),
                'code_expires_at' => self::moment($row->code_expires_at) ?? $now,
                'code_used_at' => self::moment($row->code_used_at) ?? $now,
                'access_hash' => is_string($row->access_hash) ? $row->access_hash : null,
                'access_expires_at' => self::moment($row->access_expires_at),
                'refresh_hash' => self::text($row->refresh_hash),
                'refresh_expires_at' => self::moment($row->refresh_expires_at),
                'previous_refresh_hash' => is_string($row->previous_refresh_hash) ? $row->previous_refresh_hash : null,
                'rotated_at' => self::moment($row->rotated_at),
                'last_used_at' => self::moment($row->last_used_at),
                'expires_at' => self::moment($row->expires_at) ?? $now,
                'imported_at' => $now,
                'created_at' => self::moment($row->created_at) ?? $now,
            ]);
            if (! $dryRun) {
                $grant->save();
            }
            $counts['grants_imported']++;
        }

        return $counts;
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function moment(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value) : null;
    }
}
