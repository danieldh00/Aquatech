<?php

namespace App\Domains\Orderpick\Dpd;

use App\Domains\Settings\Settings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * The DPD connection of the organisation (Beheer > Koppelingen > DPD verzendlabels, ADR 0056): Delis ID, depot,
 * sender and test mode in the internal setting `dpd`; the password stays encrypted in the same setting and never
 * leaves the server.
 *
 * @phpstan-type Sender array{name: string, street: string, postcode: string, city: string, phone: string, email: string}
 * @phpstan-type DpdConfig array{enabled: bool, test: bool, delis_id: string, depot: string, sender: Sender}
 */
final class DpdSettings
{
    public const string KEY = 'dpd';

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return DpdConfig
     */
    public function config(): array
    {
        return self::clean($this->settings->array(self::KEY));
    }

    public function password(): string
    {
        $stored = $this->settings->array(self::KEY)['password'] ?? null;
        if (! is_string($stored) || $stored === '') {
            return '';
        }
        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return '';
        }
    }

    /**
     * What is still missing before labels can be made (Dutch names of the fields).
     *
     * @return list<string>
     */
    public function missing(): array
    {
        $config = $this->config();
        $missing = [];
        foreach ([
            'Delis ID' => $config['delis_id'], 'wachtwoord' => $this->password(), 'depot' => $config['depot'],
            'naam afzender' => $config['sender']['name'], 'straat afzender' => $config['sender']['street'],
            'postcode afzender' => $config['sender']['postcode'], 'plaats afzender' => $config['sender']['city'],
            'e-mailadres afzender' => $config['sender']['email'],
        ] as $label => $value) {
            if ($value === '') {
                $missing[] = $label;
            }
        }

        return $missing;
    }

    public function ready(): bool
    {
        return $this->config()['enabled'] && $this->missing() === [];
    }

    /**
     * The connection as Beheer shows it: never the password, only whether it is set.
     *
     * @return array<string, mixed>
     */
    public function view(): array
    {
        return [...$this->config(), 'password_set' => $this->password() !== '', 'missing' => $this->missing(), 'ready' => $this->ready()];
    }

    /**
     * Stores validated input. An empty or missing password keeps the stored one.
     *
     * @param  DpdConfig  $config
     */
    public function save(array $config, ?string $password): void
    {
        $stored = $this->settings->array(self::KEY)['password'] ?? null;
        $value = self::clean($config);
        if ($password !== null && $password !== '') {
            $value['password'] = Crypt::encryptString($password);
        } elseif (is_string($stored) && $stored !== '') {
            $value['password'] = $stored;
        }
        $this->settings->set(self::KEY, $value);
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return DpdConfig
     */
    private static function clean(array $raw): array
    {
        $sender = is_array($raw['sender'] ?? null) ? $raw['sender'] : [];
        $text = static fn (mixed $value, int $max): string => is_string($value) ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', $value)), 0, $max) : '';
        $depot = str_replace(' ', '', $text($raw['depot'] ?? '', 10));

        return [
            'enabled' => ($raw['enabled'] ?? false) === true,
            'test' => ($raw['test'] ?? true) !== false,
            'delis_id' => str_replace(' ', '', $text($raw['delis_id'] ?? '', 10)),
            'depot' => preg_match('/^\d{4}$/', $depot) === 1 ? $depot : '',
            'sender' => [
                'name' => $text($sender['name'] ?? '', 35),
                'street' => $text($sender['street'] ?? '', 60),
                'postcode' => mb_strtoupper(str_replace([' ', '-'], '', $text($sender['postcode'] ?? '', 9))),
                'city' => $text($sender['city'] ?? '', 35),
                'phone' => $text($sender['phone'] ?? '', 30),
                'email' => $text($sender['email'] ?? '', 50),
            ],
        ];
    }
}
