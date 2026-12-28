<?php

namespace App\Domains\Orderpick\Dpd;

use App\Domains\Orderpick\PickOrder;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * DPD Nederland Shipper Webservice (REST/JSON, ADR 0056): log in (token about 24 hours, kept encrypted in the cache),
 * store one shipment and get the label (PDF, A6) with the tracking code. Fixed addresses, never input of a user;
 * test mode uses the test environment of DPD (labels there are not valid). Ported from hub/backend/src/webshop/dpd.js.
 *
 * @phpstan-import-type DpdConfig from DpdSettings
 */
final class DpdClient
{
    public const string LIVE = 'https://wsshipper.dpd.nl';

    public const string TEST = 'https://wsshippertest.dpd.nl';

    public const string LOGIN_PATH = '/rest/services/LoginService/V2_1/getAuth';

    public const string STORE_PATH = '/rest/services/ShipmentService/V3_5/storeOrders';

    private const int TIMEOUT_SECONDS = 20;

    /** The longest a label can take: log in and store, and both once more after an expired token. */
    public const int MAX_SECONDS = 4 * self::TIMEOUT_SECONDS;

    /** Heaviest parcel DPD takes, in decagram (31.5 kg). */
    public const int MAX_WEIGHT_DECAGRAM = 3150;

    /** Weight of a shipment whose articles have no weight. */
    public const int FALLBACK_GRAMS = 1000;

    public function __construct(private readonly DpdSettings $settings) {}

    /**
     * Logs in with the stored details (fresh token) and returns the depot of the account.
     *
     * @return array{depot: string, test: bool}
     *
     * @throws DpdError
     */
    public function check(): array
    {
        $config = $this->settings->config();
        if ($config['delis_id'] === '' || $this->settings->password() === '') {
            throw new DpdError(__('orderpick.dpd_fill_first'));
        }
        $auth = $this->login($config, true);

        return ['depot' => $auth['depot'], 'test' => $config['test']];
    }

    /**
     * Stores one shipment at DPD.
     *
     * @param  int  $grams  weight of what is in the shipment
     * @return array{pdf: string, tracking_code: string}
     *
     * @throws DpdError
     */
    public function create(PickOrder $order, int $shipmentNumber, int $grams): array
    {
        if (! $this->settings->ready()) {
            throw new DpdError(__('orderpick.label_not_configured'));
        }
        $config = $this->settings->config();
        $request = self::shipmentRequest($config, $order, $shipmentNumber, $grams);
        $answer = $this->store($config, $request, false);
        if (self::authRejected($answer['status'], $answer['body'])) {
            // An expired or revoked token: log in once more.
            $answer = $this->store($config, $request, true);
            if (self::authRejected($answer['status'], $answer['body'])) {
                throw new DpdError(__('orderpick.dpd_login_refused'), 401);
            }
        }
        $result = self::dig($answer['body'], 'orderResult');
        $faults = [];
        foreach (self::listAt($result, 'shipmentResponses') as $response) {
            foreach (self::listAt($response, 'faults') as $fault) {
                $text = is_string($fault) ? $fault : self::dig($fault, 'message') ?? self::dig($fault, 'faultCode');
                if (is_string($text) && $text !== '') {
                    $faults[] = $text;
                }
            }
        }
        $faults = array_slice($faults, 0, 3);
        $tracking = self::dig($result, 'shipmentResponses', 0, 'parcelInformation', 0, 'parcelLabelNumber');
        $tracking = is_string($tracking) || is_int($tracking) ? mb_substr(trim((string) $tracking), 0, 40) : '';
        $base64 = self::dig($result, 'parcellabelsPDF');
        $pdf = is_string($base64) ? (string) base64_decode($base64, true) : '';
        if ($answer['status'] < 200 || $answer['status'] >= 300 || $faults !== [] || $tracking === '' || ! str_starts_with($pdf, '%PDF')) {
            $detail = $faults === [] ? '' : ': '.mb_substr(implode('; ', $faults), 0, 300);
            // Only a fault or a 4xx without a parcel number is a definite no; anything else may be a parcel without a usable answer.
            $refused = $faults !== [] || ($answer['status'] >= 400 && $answer['status'] < 500 && $answer['status'] !== 408);
            if ($tracking !== '' || ! $refused) {
                throw new DpdError(__('orderpick.dpd_unexpected'), $answer['status'], maybeMade: true);
            }

            throw new DpdError(__('orderpick.dpd_refused').$detail, $answer['status']);
        }

        return ['pdf' => $pdf, 'tracking_code' => $tracking];
    }

    /**
     * The storeOrders request without the authentication (added per attempt).
     *
     * @param  DpdConfig  $config
     * @return array<string, mixed>
     *
     * @throws DpdError
     */
    public static function shipmentRequest(array $config, PickOrder $order, int $shipmentNumber, int $grams): array
    {
        $address = $order->address;
        $clean = static fn (mixed $value, int $max): string => is_string($value) ? mb_substr(trim((string) preg_replace('/[\x00-\x1f\x7f]+|\s+/u', ' ', $value)), 0, $max) : '';
        $street = $clean($address['street'] ?? '', 35);
        $houseNo = $clean(trim(($address['house_number'] ?? '').' '.($address['addition'] ?? '')), 8);
        $postcode = mb_strtoupper(str_replace([' ', '-'], '', $clean($address['postcode'] ?? '', 9)));
        $city = $clean($address['city'] ?? '', 35);
        if ($street === '' || $postcode === '' || $city === '') {
            throw new DpdError(__('orderpick.dpd_address'));
        }
        $email = $clean($order->email, 50);
        if ($email === '') {
            throw new DpdError(__('orderpick.dpd_email'));
        }
        $weight = max(1, (int) round(($grams > 0 ? $grams : self::FALLBACK_GRAMS) / 10));
        if ($weight > self::MAX_WEIGHT_DECAGRAM) {
            throw new DpdError(__('orderpick.dpd_too_heavy'));
        }
        $company = $clean($address['company'] ?? '', 35);
        $name = $clean($address['name'] ?? $order->name, 35);
        $phone = $clean($order->phone ?? '', 30);
        [$senderStreet, $senderNo] = self::splitStreet($config['sender']['street']);
        $recipient = array_filter([
            'name1' => $company !== '' ? $company : ($name !== '' ? $name : 'Klant'),
            'name2' => $company !== '' ? $name : '',
            'street' => $street,
            'houseNo' => $houseNo,
            'country' => mb_strtoupper($clean($address['country'] ?? 'NL', 2)) ?: 'NL',
            'zipCode' => $postcode,
            'city' => $city,
            'contact' => $name,
            'phone' => $phone,
            'email' => $email,
        ], static fn (string $value): bool => $value !== '');
        $sender = array_filter([
            'name1' => $config['sender']['name'], 'street' => $senderStreet, 'houseNo' => $senderNo, 'country' => 'NL',
            'zipCode' => $config['sender']['postcode'], 'city' => $config['sender']['city'], 'phone' => $config['sender']['phone'], 'email' => $config['sender']['email'],
        ], static fn (string $value): bool => $value !== '');

        return [
            'storeOrders' => [
                'printOptions' => ['printerLanguage' => 'PDF', 'paperFormat' => 'A6'],
                'order' => [[
                    'generalShipmentData' => [
                        'sendingDepot' => $config['depot'],
                        'product' => $order->customerGroup === 'zakelijk' ? 'B2B' : 'B2C',
                        'sender' => $sender,
                        'recipient' => $recipient,
                    ],
                    'parcels' => [['customerReferenceNumber1' => self::reference($order, $shipmentNumber), 'weight' => $weight]],
                    'productAndServiceData' => ['orderType' => 'consignment'],
                ]],
            ],
        ];
    }

    /** The reference of a shipment on the parcel, to find it in the portal of DPD. */
    public static function reference(PickOrder $order, int $shipmentNumber): string
    {
        return mb_substr($order->number.($shipmentNumber > 1 ? '-'.$shipmentNumber : ''), 0, 35);
    }

    /**
     * "Hoofdstraat 12 A" as street and house number; without a recognisable number everything is the street.
     *
     * @return array{0: string, 1: string}
     */
    public static function splitStreet(string $line): array
    {
        if (preg_match('/^(.*?\S)[\s,]+(\d+[A-Za-z0-9\-\/ ]{0,7})$/u', trim($line), $match) === 1) {
            return [mb_substr($match[1], 0, 35), trim($match[2])];
        }

        return [mb_substr(trim($line), 0, 35), ''];
    }

    /**
     * @param  DpdConfig  $config
     * @return array{token: string, depot: string}
     *
     * @throws DpdError
     */
    private function login(array $config, bool $force): array
    {
        $password = $this->settings->password();
        $key = 'dpd_token:'.($config['test'] ? 'test' : 'live').':'.hash('sha256', $config['delis_id'].':'.$password);
        if (! $force) {
            $cached = Cache::get($key);
            if (is_string($cached)) {
                try {
                    $decoded = json_decode(Crypt::decryptString($cached), true);
                } catch (DecryptException) {
                    $decoded = null;
                }
                if (is_array($decoded) && is_string($decoded['token'] ?? null) && is_string($decoded['depot'] ?? null)) {
                    return ['token' => $decoded['token'], 'depot' => $decoded['depot']];
                }
            }
        }
        $answer = $this->post(self::host($config).self::LOGIN_PATH, ['delisId' => $config['delis_id'], 'password' => $password, 'messageLanguage' => 'nl_NL']);
        if (self::authRejected($answer['status'], $answer['body'])) {
            throw new DpdError(__('orderpick.dpd_login_refused'), 401);
        }
        $token = self::dig($answer['body'], 'getAuthResponse', 'return', 'authToken');
        $token = is_string($token) ? $token : '';
        if ($answer['status'] < 200 || $answer['status'] >= 300 || $token === '') {
            throw new DpdError(__('orderpick.dpd_unexpected'), $answer['status']);
        }
        $depot = self::dig($answer['body'], 'getAuthResponse', 'return', 'depot');
        $depot = is_string($depot) || is_int($depot) ? mb_substr((string) $depot, 0, 10) : '';
        Cache::put($key, Crypt::encryptString((string) json_encode(['token' => $token, 'depot' => $depot])), now()->addHours(23));

        return ['token' => $token, 'depot' => $depot];
    }

    /**
     * Logs in (fresh when `$force`) and posts the shipment.
     *
     * @param  DpdConfig  $config
     * @param  array<string, mixed>  $request
     * @return array{status: int, body: array<array-key, mixed>}
     *
     * @throws DpdError
     */
    private function store(array $config, array $request, bool $force): array
    {
        $auth = $this->login($config, $force);
        $request['authentication'] = ['delisId' => $config['delis_id'], 'authToken' => $auth['token'], 'messageLanguage' => 'nl_NL'];

        try {
            return $this->post(self::host($config).self::STORE_PATH, $request);
        } catch (DpdError $error) {
            // Without a connection (cURL 5, 6 and 7) nothing was sent; after a timeout DPD may have made the parcel.
            throw new DpdError($error->getMessage(), $error->httpStatus, $error, preg_match('/cURL error [567]\b/', (string) $error->getPrevious()?->getMessage()) !== 1);
        }
    }

    /** A value deep in a decoded JSON answer, or null when a step is missing. */
    private static function dig(mixed $value, string|int ...$path): mixed
    {
        foreach ($path as $step) {
            if (! is_array($value) || ! array_key_exists($step, $value)) {
                return null;
            }
            $value = $value[$step];
        }

        return $value;
    }

    /**
     * A list in a decoded JSON answer ([] when missing).
     *
     * @return list<mixed>
     */
    private static function listAt(mixed $value, string $key): array
    {
        $found = self::dig($value, $key);

        return is_array($found) ? array_values($found) : [];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{status: int, body: array<array-key, mixed>}
     *
     * @throws DpdError
     */
    private function post(string $url, array $body): array
    {
        try {
            $response = Http::acceptJson()->asJson()->timeout(self::TIMEOUT_SECONDS)->post($url, $body);
        } catch (ConnectionException $error) {
            throw new DpdError(__('orderpick.dpd_unreachable'), 0, $error);
        }
        $json = $response->json();

        return ['status' => $response->status(), 'body' => is_array($json) ? $json : []];
    }

    /**
     * @param  array<array-key, mixed>  $body
     */
    private static function authRejected(int $status, array $body): bool
    {
        return $status === 401 || $status === 403 || str_contains((string) json_encode($body), 'DELICOM_ERR_AUTHENTICATION');
    }

    /**
     * @param  DpdConfig  $config
     */
    private static function host(array $config): string
    {
        return $config['test'] ? self::TEST : self::LIVE;
    }
}
