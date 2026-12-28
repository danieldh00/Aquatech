<?php

namespace App\Domains\Backups;

use App\Domains\Settings\Settings;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

/**
 * Proof that the app key in the vault opens the data (Melding: TAK-0539). A small known value is stored encrypted with the
 * app key and travels along in every dump; the restore test on the home Proxmox (servertaak 0022) opens it with the key
 * from the vault. The fingerprint lets a person compare the key on the server with the copy in the vault without seeing it.
 */
final class KeyProof
{
    private const string SETTING = 'backupKeyProof';

    private const string VALUE = 'aquatech-sleutelproef';

    public function __construct(private readonly Settings $settings) {}

    /** Stores the known value when it is missing or was made with another key. */
    public function store(): void
    {
        if (! $this->opens()) {
            $this->settings->set(self::SETTING, ['enc' => Crypt::encryptString(self::VALUE)]);
        }
    }

    /** Whether there is a proof in this database at all (a backup from before this feature has none). */
    public function stored(): bool
    {
        return $this->settings->isStored(self::SETTING);
    }

    /** Whether the key this app runs with opens the stored value. */
    public function opens(): bool
    {
        $stored = $this->settings->array(self::SETTING)['enc'] ?? null;
        try {
            return is_string($stored) && Crypt::decryptString($stored) === self::VALUE;
        } catch (RuntimeException) {
            // A DecryptException for another key; a plain RuntimeException for a key of the wrong length (pasted badly).
            return false;
        }
    }

    /**
     * The first 12 characters of the SHA-256 of the app key, without white space; the server scripts take it the same way
     * (app_key_fingerprint in ops/servertaken/back-up-lib.sh).
     */
    public static function fingerprint(): string
    {
        $key = config('app.key');

        return is_string($key) && trim($key) !== '' ? substr(hash('sha256', (string) preg_replace('/\s+/', '', $key)), 0, 12) : '';
    }
}
