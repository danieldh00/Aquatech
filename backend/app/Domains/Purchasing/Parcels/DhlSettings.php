<?php

namespace App\Domains\Purchasing\Parcels;

use App\Domains\Settings\Settings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * The key of "Shipment Tracking - Unified" of DHL (Beheer > Koppelingen > Track & trace, Melding: TAK-0649), encrypted in the
 * internal setting `dhlTracking`. The key never leaves the server.
 */
final class DhlSettings
{
    public const string KEY = 'dhlTracking';

    public function __construct(private readonly Settings $settings) {}

    public function key(): string
    {
        $stored = $this->settings->array(self::KEY)['key'] ?? null;
        if (! is_string($stored) || $stored === '') {
            return '';
        }
        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return '';
        }
    }

    public function save(string $key): void
    {
        $this->settings->set(self::KEY, ['key' => $key === '' ? '' : Crypt::encryptString($key)]);
    }
}
