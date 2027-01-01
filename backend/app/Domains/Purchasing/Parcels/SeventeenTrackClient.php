<?php

namespace App\Domains\Purchasing\Parcels;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * The API of 17TRACK, version 2.4 (Melding: TAK-0649): follow a parcel number and ask where it is. Only the number and
 * the carrier are sent, never anything about the customer or the order. Fixed address.
 *
 * @phpstan-type Accepted array<string, array<array-key, mixed>>
 * @phpstan-type Answer array{accepted: Accepted, rejected: array<string, int>}
 */
final class SeventeenTrackClient
{
    public const string BASE = 'https://api.17track.net/track/v2.4';

    /** At most this many numbers in one question. */
    public const int BATCH = 40;

    public const int ALREADY_REGISTERED = -18019901;

    public const int NOT_REGISTERED = -18019902;

    public const int CARRIER_UNKNOWN = -18019903;

    public const int NO_NEWS = -18019909;

    private const int TIMEOUT_SECONDS = 20;

    public function __construct(private readonly SeventeenTrackSettings $settings) {}

    /**
     * Starts following numbers; every new number costs one of the monthly quota.
     *
     * @param  list<array{number: string, carrier: int|null}>  $parcels
     * @return Answer
     *
     * @throws SeventeenTrackError
     */
    public function register(array $parcels): array
    {
        return self::answer($this->send('register', self::items($parcels)));
    }

    /**
     * The last news of numbers that are followed; costs no quota.
     *
     * @param  list<array{number: string, carrier: int|null}>  $parcels
     * @return Answer
     *
     * @throws SeventeenTrackError
     */
    public function news(array $parcels): array
    {
        return self::answer($this->send('gettrackinfo', self::items($parcels)));
    }

    /**
     * How many numbers can still be added; also the check of the key.
     *
     * @return array{total: int, left: int}
     *
     * @throws SeventeenTrackError
     */
    public function quota(): array
    {
        $data = $this->send('getquota', []);
        $number = static fn (string $key): int => is_numeric($data[$key] ?? null) ? (int) $data[$key] : 0;

        return ['total' => $number('quota_total'), 'left' => $number('quota_remain')];
    }

    /**
     * @param  list<array{number: string, carrier: int|null}>  $parcels
     * @return list<array<string, string|int>>
     */
    private static function items(array $parcels): array
    {
        return array_map(static fn (array $parcel): array => ['number' => $parcel['number'], ...($parcel['carrier'] === null ? [] : ['carrier' => $parcel['carrier']])], $parcels);
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return Answer
     */
    private static function answer(array $data): array
    {
        $accepted = [];
        foreach (is_array($data['accepted'] ?? null) ? $data['accepted'] : [] as $row) {
            if (is_array($row) && is_string($row['number'] ?? null)) {
                $accepted[strtoupper($row['number'])] = $row;
            }
        }
        $rejected = [];
        foreach (is_array($data['rejected'] ?? null) ? $data['rejected'] : [] as $row) {
            if (is_array($row) && is_string($row['number'] ?? null)) {
                $code = is_array($row['error'] ?? null) ? ($row['error']['code'] ?? 0) : 0;
                $rejected[strtoupper($row['number'])] = is_numeric($code) ? (int) $code : 0;
            }
        }

        return ['accepted' => $accepted, 'rejected' => $rejected];
    }

    /**
     * @param  list<array<string, string|int>>  $body
     * @return array<array-key, mixed>
     *
     * @throws SeventeenTrackError
     */
    private function send(string $path, array $body): array
    {
        $key = $this->settings->key();
        if ($key === '') {
            throw new SeventeenTrackError(SeventeenTrackError::KEY, 'Vul eerst de sleutel van 17TRACK in.');
        }
        try {
            $response = Http::withHeaders(['17token' => $key])->acceptJson()->asJson()->withoutRedirecting()->timeout(self::TIMEOUT_SECONDS)->post(self::BASE.'/'.$path, $body);
        } catch (ConnectionException) {
            throw new SeventeenTrackError(SeventeenTrackError::DOWN, '17TRACK is niet bereikbaar. Probeer het later opnieuw.');
        }
        $json = $response->json();
        $data = is_array($json) && is_array($json['data'] ?? null) ? $json['data'] : [];
        $first = is_array($data['errors'] ?? null) ? ($data['errors'][0] ?? null) : null;
        $code = is_array($first) && is_numeric($first['code'] ?? null) ? (int) $first['code'] : 0;
        if ($response->status() === 401 || $response->status() === 403 || in_array($code, [-18010001, -18010002, -18010003, -18010004], true)) {
            throw new SeventeenTrackError(SeventeenTrackError::KEY, '17TRACK weigert de sleutel. Kijk of je hem goed hebt overgenomen.');
        }
        if ($response->status() === 429 || in_array($code, [-18019907, -18019908], true)) {
            throw new SeventeenTrackError(SeventeenTrackError::LIMIT, 'Het tegoed van 17TRACK is op of er zijn te veel vragen tegelijk gesteld.');
        }
        if (! $response->successful() || $code !== 0 || $data === []) {
            throw new SeventeenTrackError(SeventeenTrackError::DOWN, '17TRACK gaf een fout (status '.$response->status().($code === 0 ? '' : ', code '.$code).').');
        }

        return $data;
    }
}
