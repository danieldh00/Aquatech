<?php

namespace App\Domains\Adres\Route;

use App\Domains\Adres\AddressLookup;
use App\Domains\Adres\AddressText;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Distance and driving time by road between two addresses, there and back (TAK-0364). PDOK turns an address into a
 * point, openrouteservice (HeiGIT) gives the route between two points. PDOK gets postcode and house number, or
 * only the postcode, or a text that is just a place; the route service gets coordinates only. Neither ever gets a name. Both addresses
 * are fixed, never input of a user. Answers are remembered, so a quote that is opened again asks nothing.
 */
final class DrivingRoute
{
    public const string URL = 'https://api.heigit.org/openrouteservice/v2/directions/driving-car';

    private const int TIMEOUT_SECONDS = 6;

    private const int CACHE_SECONDS = 2_592_000;

    public function __construct(private readonly RouteSettings $settings) {}

    /**
     * Kilometres and minutes there and back, both in hundredths.
     *
     * @return array{km_hundredths: int, minutes_hundredths: int}
     *
     * @throws RouteUnavailable
     */
    public function roundTrip(string $from, string $to): array
    {
        if (! $this->settings->ready()) {
            throw new RouteUnavailable('De kaartdienst staat niet aan. Vul afstand en reistijd zelf in.');
        }
        $start = $this->point($from, 'Het vertrekadres is niet gevonden. Controleer het bij de offerte-instellingen.');
        $end = $this->point($to, 'Het werkadres is niet gevonden. Vul afstand en reistijd zelf in.');
        if ($start === $end) {
            return ['km_hundredths' => 0, 'minutes_hundredths' => 0];
        }
        $key = "route:$start|$end";
        $cached = Cache::get($key);
        if (is_array($cached) && is_int($cached['km_hundredths'] ?? null) && is_int($cached['minutes_hundredths'] ?? null)) {
            return ['km_hundredths' => $cached['km_hundredths'], 'minutes_hundredths' => $cached['minutes_hundredths']];
        }
        $route = $this->drive($start, $end);
        Cache::put($key, $route, self::CACHE_SECONDS);

        return $route;
    }

    /** Asks one fixed route (Nunspeet to Zwolle) past the cache, to test the key. */
    public function check(): void
    {
        $this->drive('5.7849,52.3758', '6.0944,52.5126');
    }

    /**
     * What goes to PDOK: postcode and house number, else the postcode, else a text of one part (a place). Never a part of
     * a longer text without postcode: that can be a name.
     *
     * @return array{query: string, filter: string}|null
     */
    private function question(string $address): ?array
    {
        $candidate = AddressText::candidates($address)[0] ?? null;
        if ($candidate !== null) {
            return [
                'query' => $candidate['postcode'].' '.$candidate['house_number'],
                'filter' => '&fq='.rawurlencode('type:adres').'&fq='.rawurlencode('postcode:'.$candidate['postcode']).'&fq='.rawurlencode('huisnummer:'.$candidate['house_number']),
            ];
        }
        $place = preg_match('/\b[1-9]\d{3} ?[A-Z]{2}\b/i', $address, $match) === 1 ? $match[0] : trim($address);

        return $place === '' || preg_match('/[\r\n,]/', $place) === 1 ? null : ['query' => mb_substr($place, 0, 100), 'filter' => '&fq='.rawurlencode('type:(woonplaats OR postcode)')];
    }

    /** The point of an address as "lon,lat". */
    private function point(string $address, string $notFound): string
    {
        $question = $this->question($address);
        if ($question === null) {
            throw new RouteUnavailable($notFound);
        }
        $key = 'route-punt:'.hash('sha256', mb_strtolower($question['query']));
        $cached = Cache::get($key);
        if (is_string($cached)) {
            return $cached;
        }
        $response = $this->get(AddressLookup::URL.'?'.http_build_query(['q' => $question['query'], 'rows' => 1, 'fl' => 'centroide_ll']).$question['filter'], []);
        $point = $response->successful() ? $response->json('response.docs.0.centroide_ll') : null;
        if (! is_string($point) || preg_match('/^POINT\((\d{1,2}\.\d+) (\d{2}\.\d+)\)$/', $point, $match) !== 1) {
            throw new RouteUnavailable($response->successful() ? $notFound : 'De adresdienst gaf geen antwoord. Vul afstand en reistijd zelf in.');
        }
        $found = $match[1].','.$match[2];
        Cache::put($key, $found, self::CACHE_SECONDS);

        return $found;
    }

    /**
     * @return array{km_hundredths: int, minutes_hundredths: int}
     */
    private function drive(string $start, string $end): array
    {
        $response = $this->get(self::URL.'?'.http_build_query(['start' => $start, 'end' => $end]), ['Authorization' => $this->settings->apiKey()]);
        if (in_array($response->status(), [401, 403], true)) {
            throw new RouteUnavailable('De kaartdienst weigerde de sleutel.');
        }
        if ($response->status() === 429) {
            throw new RouteUnavailable('De daglimiet van de kaartdienst is bereikt. Vul afstand en reistijd zelf in.');
        }
        $metres = $response->json('features.0.properties.summary.distance');
        $seconds = $response->json('features.0.properties.summary.duration');
        if (! $response->successful() || ! is_numeric($metres) || ! is_numeric($seconds)) {
            throw new RouteUnavailable('De kaartdienst vond geen route. Vul afstand en reistijd zelf in.');
        }

        // Metres x 2 / 1000 km and seconds x 2 / 60 minutes, in hundredths; minutes rounded to whole ones.
        return ['km_hundredths' => (int) round((float) $metres / 5), 'minutes_hundredths' => 100 * (int) round((float) $seconds / 30)];
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function get(string $url, array $headers): Response
    {
        try {
            return Http::acceptJson()->withHeaders($headers)->withoutRedirecting()->timeout(self::TIMEOUT_SECONDS)->get($url);
        } catch (ConnectionException) {
            // Never the exception itself: its text holds the full address of the call.
            throw new RouteUnavailable('De kaartdienst is niet bereikbaar. Vul afstand en reistijd zelf in.');
        }
    }
}
