<?php

namespace App\Domains\Purchasing\Shipments\Transport\Go;

use App\Domains\Settings\Settings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * The GO! Express link of the organisation (Beheer > Koppelingen > GO! Express, Melding: TAK-0035): account details,
 * which carrier in AquaTech is GO!, the default service and pickup window, our own address (pickup for sales, delivery
 * for purchases) and the size and weight limits per collo per service. Stored in the internal setting `goExpress`;
 * the password stays encrypted in the same setting and never leaves the server.
 *
 * @phpstan-type GoAddress array{name: string, street: string, house_number: string, postcode: string, city: string, country: string, phone: string, email: string}
 * @phpstan-type GoService array{key: string, label: string, code: string, max_girth_mm: int|null, max_length_mm: int|null, max_weight_grams: int|null, max_pallet_weight_grams: int|null}
 * @phpstan-type GoConfig array{enabled: bool, test: bool, username: string, customer_id: string, responsible_station: string, supplier_id: string|null, default_service: string, pickup_from: string, pickup_to: string, address: GoAddress, services: list<GoService>}
 */
final class GoSettings
{
    public const string KEY = 'goExpress';

    /**
     * The services of GO! (per their documentation): Overnight in the country, Worldwide abroad and Letter for documents.
     * The service code sent to GO! is editable in Beheer, because it can differ per account.
     */
    public const array SERVICES = [
        'overnight' => ['label' => 'Overnight', 'code' => 'ON'],
        'worldwide' => ['label' => 'Worldwide', 'code' => 'INT'],
        'letter' => ['label' => 'Letter', 'code' => 'LET'],
    ];

    public const int MAX_MM = 10000;

    public const int MAX_GRAMS = 5000000;

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return GoConfig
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
     * One service by key; unknown keys give the default service.
     *
     * @return GoService
     */
    public function service(string $key): array
    {
        $config = $this->config();
        foreach ($config['services'] as $service) {
            if ($service['key'] === $key) {
                return $service;
            }
        }
        foreach ($config['services'] as $service) {
            if ($service['key'] === $config['default_service']) {
                return $service;
            }
        }

        return $config['services'][0];
    }

    /**
     * What is still missing before orders can be registered (Dutch names of the fields).
     *
     * @return list<string>
     */
    public function missing(): array
    {
        $config = $this->config();
        $missing = [];
        foreach ([
            'gebruikersnaam' => $config['username'], 'wachtwoord' => $this->password(), 'klantnummer' => $config['customer_id'],
            'station' => $config['responsible_station'], 'transporteur' => $config['supplier_id'] ?? '',
            'naam' => $config['address']['name'], 'straat' => $config['address']['street'], 'huisnummer' => $config['address']['house_number'],
            'postcode' => $config['address']['postcode'], 'plaats' => $config['address']['city'], 'telefoon' => $config['address']['phone'],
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

    /** Whether a transport order goes with GO! (its carrier is the one chosen in the link). */
    public function isGo(string $supplierId): bool
    {
        $config = $this->config();

        return $config['enabled'] && $config['supplier_id'] !== null && $config['supplier_id'] === $supplierId;
    }

    /**
     * The link as Beheer shows it: never the password, only whether it is set.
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
     * @param  array<array-key, mixed>  $config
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
     * @return GoConfig
     */
    private static function clean(array $raw): array
    {
        $text = static fn (mixed $value, int $max): string => is_string($value) ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', $value)), 0, $max) : '';
        $time = static fn (mixed $value, string $fallback): string => is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1 ? $value : $fallback;
        $address = is_array($raw['address'] ?? null) ? $raw['address'] : [];
        $country = mb_strtoupper($text($address['country'] ?? 'NL', 2));
        $byKey = [];
        foreach (is_array($raw['services'] ?? null) ? $raw['services'] : [] as $row) {
            if (is_array($row) && is_string($row['key'] ?? null)) {
                $byKey[$row['key']] = $row;
            }
        }
        $services = [];
        foreach (self::SERVICES as $key => $defaults) {
            $row = $byKey[$key] ?? [];
            $code = $text($row['code'] ?? '', 10);
            $services[] = [
                'key' => $key,
                'label' => $defaults['label'],
                'code' => $code === '' ? $defaults['code'] : $code,
                'max_girth_mm' => self::whole($row['max_girth_mm'] ?? null, self::MAX_MM),
                'max_length_mm' => self::whole($row['max_length_mm'] ?? null, self::MAX_MM),
                'max_weight_grams' => self::whole($row['max_weight_grams'] ?? null, self::MAX_GRAMS),
                'max_pallet_weight_grams' => self::whole($row['max_pallet_weight_grams'] ?? null, self::MAX_GRAMS),
            ];
        }
        $supplier = $raw['supplier_id'] ?? null;
        $default = is_string($raw['default_service'] ?? null) && isset(self::SERVICES[$raw['default_service']]) ? $raw['default_service'] : 'overnight';

        return [
            'enabled' => ($raw['enabled'] ?? false) === true,
            'test' => ($raw['test'] ?? true) !== false,
            'username' => $text($raw['username'] ?? '', 60),
            'customer_id' => str_replace(' ', '', $text($raw['customer_id'] ?? '', 20)),
            'responsible_station' => mb_strtoupper(str_replace(' ', '', $text($raw['responsible_station'] ?? '', 3))),
            'supplier_id' => is_string($supplier) && preg_match('/^[0-9a-f-]{36}$/i', $supplier) === 1 ? $supplier : null,
            'default_service' => $default,
            'pickup_from' => $time($raw['pickup_from'] ?? null, '13:00'),
            'pickup_to' => $time($raw['pickup_to'] ?? null, '17:00'),
            'address' => [
                'name' => $text($address['name'] ?? '', 40),
                'street' => $text($address['street'] ?? '', 60),
                'house_number' => $text($address['house_number'] ?? '', 10),
                'postcode' => mb_strtoupper(str_replace(' ', '', $text($address['postcode'] ?? '', 10))),
                'city' => $text($address['city'] ?? '', 40),
                'country' => preg_match('/^[A-Z]{2}$/', $country) === 1 ? $country : 'NL',
                'phone' => $text($address['phone'] ?? '', 30),
                'email' => $text($address['email'] ?? '', 80),
            ],
            'services' => $services,
        ];
    }

    private static function whole(mixed $value, int $max): ?int
    {
        return is_int($value) && $value >= 1 && $value <= $max ? $value : null;
    }
}
