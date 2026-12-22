<?php

namespace App\Domains\Adres\Route;

use App\Domains\Settings\Settings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * The route service (Beheer > Koppelingen > Reistijd, TAK-0364): on or off and the API key of openrouteservice, in the
 * internal setting `routeService`. The key stays encrypted and never leaves the server.
 */
final class RouteSettings
{
    public const string KEY = 'routeService';

    public function __construct(private readonly Settings $settings) {}

    public function enabled(): bool
    {
        return ($this->settings->array(self::KEY)['enabled'] ?? false) === true;
    }

    public function apiKey(): string
    {
        $stored = $this->settings->array(self::KEY)['api_key'] ?? null;
        if (! is_string($stored) || $stored === '') {
            return '';
        }
        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return '';
        }
    }

    /** Whether distance and time can be looked up: switched on and a key entered. */
    public function ready(): bool
    {
        return $this->enabled() && $this->apiKey() !== '';
    }

    /**
     * The connection as Beheer shows it: never the key, only whether it is set.
     *
     * @return array{enabled: bool, api_key_set: bool, ready: bool}
     */
    public function view(): array
    {
        return ['enabled' => $this->enabled(), 'api_key_set' => $this->apiKey() !== '', 'ready' => $this->ready()];
    }

    /** Stores the switch and, when one is given, a new key; an empty key keeps the stored one. */
    public function save(bool $enabled, ?string $apiKey): void
    {
        $stored = $this->settings->array(self::KEY)['api_key'] ?? null;
        $value = ['enabled' => $enabled];
        if ($apiKey !== null && trim($apiKey) !== '') {
            $value['api_key'] = Crypt::encryptString(trim($apiKey));
        } elseif (is_string($stored) && $stored !== '') {
            $value['api_key'] = $stored;
        }
        $this->settings->set(self::KEY, $value);
    }
}
