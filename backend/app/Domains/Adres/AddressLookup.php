<?php

namespace App\Domains\Adres;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Looks an address up by postcode and house number in the BAG, through the PDOK Locatieserver (free, no key; fixed
 * address, never input of a user). The browser asks this server and never PDOK itself. Answers are remembered for a
 * day (the BAG changes slowly), "nothing found" for ten minutes (new buildings appear quickly).
 */
final class AddressLookup
{
    public const string URL = 'https://api.pdok.nl/bzk/locatieserver/search/v3_1/free';

    private const int TIMEOUT_SECONDS = 4;

    private const int CACHE_SECONDS = 86_400;

    private const int CACHE_EMPTY_SECONDS = 600;

    /** How many questions go to PDOK at the same time when a file with many addresses is checked. */
    private const int POOL_SIZE = 8;

    /**
     * One address, or null when the combination does not exist or needs an addition that was not given.
     *
     * @throws AddressUnavailable
     */
    public function find(string $postcode, string $houseNumber, string $suffix = ''): ?Address
    {
        return $this->findMany([['postcode' => $postcode, 'house_number' => $houseNumber, 'suffix' => $suffix]])[0];
    }

    /**
     * Several addresses at once; the answers have the order of the questions. Questions for the same postcode and
     * number share one call to PDOK.
     *
     * @param  list<array{postcode: string, house_number: string, suffix: string}>  $questions
     * @return list<Address|null>
     *
     * @throws AddressUnavailable
     */
    public function findMany(array $questions): array
    {
        /** @var array<string, list<array<string, string>>> $docsByKey */
        $docsByKey = [];
        $missing = [];
        foreach ($questions as $question) {
            $key = $this->key($question['postcode'], $question['house_number']);
            if (! isset($docsByKey[$key])) {
                $cached = Cache::get($key);
                if (is_array($cached)) {
                    /** @var list<array<string, string>> $cached */
                    $docsByKey[$key] = $cached;
                } else {
                    $missing[$key] = $question;
                }
            }
        }

        foreach (array_chunk($missing, self::POOL_SIZE, true) as $chunk) {
            foreach ($this->fetch($chunk) as $key => $docs) {
                $docsByKey[$key] = $docs;
                Cache::put($key, $docs, $docs === [] ? self::CACHE_EMPTY_SECONDS : self::CACHE_SECONDS);
            }
        }

        $found = [];
        foreach ($questions as $question) {
            $found[] = $this->pick($docsByKey[$this->key($question['postcode'], $question['house_number'])] ?? [], $question['suffix']);
        }

        return $found;
    }

    /**
     * Every BAG address of a postcode and house number, as PDOK gives them (cleaned, remembered like findMany): for a
     * caller that chooses itself, such as the shop's address field that tells an unknown addition apart.
     *
     * @return list<array<string, string>>
     *
     * @throws AddressUnavailable
     */
    public function docs(string $postcode, string $houseNumber): array
    {
        $key = $this->key($postcode, $houseNumber);
        $cached = Cache::get($key);
        if (is_array($cached)) {
            /** @var list<array<string, string>> $cached */
            return $cached;
        }
        $docs = $this->fetch([$key => ['postcode' => $postcode, 'house_number' => $houseNumber, 'suffix' => '']])[$key] ?? [];
        Cache::put($key, $docs, $docs === [] ? self::CACHE_EMPTY_SECONDS : self::CACHE_SECONDS);

        return $docs;
    }

    private function key(string $postcode, string $houseNumber): string
    {
        return 'pdok:'.$postcode.'|'.$houseNumber;
    }

    /**
     * @param  array<string, array{postcode: string, house_number: string, suffix: string}>  $chunk
     * @return array<string, list<array<string, string>>>
     */
    private function fetch(array $chunk): array
    {
        try {
            $responses = Http::pool(function (Pool $pool) use ($chunk): array {
                $requests = [];
                foreach ($chunk as $key => $question) {
                    $requests[$key] = $pool->as($key)->acceptJson()->timeout(self::TIMEOUT_SECONDS)->get(self::URL.'?'.$this->query($question));
                }

                return $requests;
            });
        } catch (ConnectionException $exception) {
            throw new AddressUnavailable('PDOK is not reachable.', 0, $exception);
        }

        $docs = [];
        foreach (array_keys($chunk) as $key) {
            $response = $responses[$key] ?? null;
            if (! $response instanceof Response || ! $response->successful()) {
                throw new AddressUnavailable('PDOK gave no usable answer.');
            }
            $docs[$key] = $this->docsOf($response);
        }

        return $docs;
    }

    /**
     * The query string of one question. Solr wants `fq` repeated, not as an array, so it is built by hand.
     *
     * @param  array{postcode: string, house_number: string, suffix: string}  $question
     */
    private function query(array $question): string
    {
        return http_build_query([
            'q' => $question['postcode'].' '.$question['house_number'],
            'rows' => 100,
            'fl' => 'straatnaam,huisnummer,huisletter,huisnummertoevoeging,postcode,woonplaatsnaam',
        ]).'&fq='.rawurlencode('type:adres').'&fq='.rawurlencode('postcode:'.$question['postcode']).'&fq='.rawurlencode('huisnummer:'.$question['house_number']);
    }

    /**
     * @return list<array<string, string>>
     */
    private function docsOf(Response $response): array
    {
        $raw = $response->json('response.docs');
        $docs = [];
        foreach (is_array($raw) ? $raw : [] as $doc) {
            if (! is_array($doc)) {
                continue;
            }
            $clean = [];
            foreach (['straatnaam', 'huisnummer', 'huisletter', 'huisnummertoevoeging', 'postcode', 'woonplaatsnaam'] as $field) {
                $clean[$field] = is_scalar($doc[$field] ?? null) ? trim((string) $doc[$field]) : '';
            }
            $docs[] = $clean;
        }

        return $docs;
    }

    /**
     * The address of the answer that fits best. With an addition it must exist; without one the plain address is
     * taken, and a number that only has addresses with an addition gives nothing (the addition is needed).
     *
     * @param  list<array<string, string>>  $docs
     */
    private function pick(array $docs, string $suffix): ?Address
    {
        $chosen = null;
        foreach ($docs as $doc) {
            $docSuffix = strtoupper((string) preg_replace('/[\s-]+/', '', $doc['huisletter'].$doc['huisnummertoevoeging']));
            if ($suffix !== '' ? $docSuffix === $suffix : $docSuffix === '') {
                $chosen = $doc;
                break;
            }
        }
        if ($chosen === null || $chosen['straatnaam'] === '' || $chosen['woonplaatsnaam'] === '') {
            return null;
        }

        return new Address(
            $chosen['straatnaam'],
            (string) (int) $chosen['huisnummer'],
            $suffix,
            AddressText::spacedPostcode(AddressText::postcode($chosen['postcode'])),
            $chosen['woonplaatsnaam'],
        );
    }
}
