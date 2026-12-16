<?php

namespace App\Domains\Purchasing\Shipments\Transport\Go;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * GO! Connect REST API (Realtime Order and Label, Shipment Tracker; Melding: TAK-0035): registers an order and gets
 * the waybill number and the label (PDF) back, cancels it, and reads the status of a waybill. Fixed addresses, never
 * input of a user; test mode uses GO!'s test environment. Basic authentication with the account from Beheer.
 *
 * The field names follow GO!'s order API (createOrder / updateOrderStatus). The documentation is only given to
 * customers, so the mapping lives in this one class and is to be checked against the test environment once the
 * account is there.
 *
 * @phpstan-import-type GoAddress from GoSettings
 *
 * @phpstan-type GoPackage array{length_cm: int, width_cm: int, height_cm: int, weight_grams: int}
 * @phpstan-type GoOrder array{reference: string, service_code: string, pickup_on: string, pickup_from: string, pickup_to: string, contents: string, consignor: GoAddress, consignee: GoAddress, packages: list<GoPackage>, instructions: string}
 */
final class GoClient
{
    public const string LIVE = 'https://ws.api.general-overnight.com';

    public const string TEST = 'https://ws-tst.api.general-overnight.com';

    public const string CREATE_PATH = '/external/ci/order/api/v1/createOrder';

    public const string STATUS_PATH = '/external/ci/order/api/v1/updateOrderStatus';

    public const string TRACKING_PATH = '/external/api/v1/hwbs/%s/tracking';

    /** Label as PDF (GO! label format code). */
    public const string LABEL_PDF = '4';

    private const int TIMEOUT_SECONDS = 25;

    public function __construct(private readonly GoSettings $settings) {}

    /**
     * Registers one order.
     *
     * @param  GoOrder  $order
     * @return array{reference: string, label_pdf: string|null}
     *
     * @throws GoError
     */
    public function create(array $order): array
    {
        $body = $this->send('post', self::CREATE_PATH, self::orderPayload($this->settings->config(), $order));
        $reference = self::text($body, ['hwbNumber', 'hwb', 'waybillNumber']);
        if ($reference === '') {
            throw new GoError('GO! gaf geen vrachtbriefnummer terug.', 502);
        }
        $label = self::text($body, ['hwbOrPackageLabel', 'label', 'labelPdf']);
        $pdf = $label === '' ? null : base64_decode($label, true);

        return ['reference' => $reference, 'label_pdf' => is_string($pdf) && str_starts_with($pdf, '%PDF') ? $pdf : null];
    }

    /**
     * Cancels a registered order (GO! allows this until two hours before pickup).
     *
     * @throws GoError
     */
    public function cancel(string $reference): void
    {
        $this->send('post', self::STATUS_PATH, ['hwbNumber' => $reference, 'orderStatus' => 'Cancelled']);
    }

    /**
     * The last status of a waybill: a code, a Dutch description and when.
     *
     * @return array{code: string, text: string, at: string|null}|null
     *
     * @throws GoError
     */
    public function status(string $reference): ?array
    {
        $body = $this->send('get', sprintf(self::TRACKING_PATH, rawurlencode($reference)), null);
        $events = $body['statuses'] ?? $body['events'] ?? $body['tracking'] ?? null;
        if (! is_array($events) || $events === []) {
            return null;
        }
        $last = end($events);
        if (! is_array($last)) {
            return null;
        }
        $code = self::text($last, ['statusCode', 'code', 'status']);
        $at = self::text($last, ['timestamp', 'dateTime', 'date']);

        return ['code' => $code, 'text' => self::text($last, ['statusDescription', 'description', 'text']), 'at' => $at === '' ? null : $at];
    }

    /**
     * Logs in with a harmless call: a tracking question for a number that does not exist. Only GO!'s "not found"
     * (404) or a normal answer means the account works; missing details, a refused login or a GO! error are errors.
     *
     * @throws GoError
     */
    public function check(): void
    {
        try {
            $this->send('get', sprintf(self::TRACKING_PATH, '00000000000'), null);
        } catch (GoError $error) {
            // 404 = the dummy waybill is unknown, which proves the login works; anything else is a real problem.
            if ($error->status !== 404) {
                throw $error;
            }
        }
    }

    /**
     * The JSON body GO! expects for an order.
     *
     * @param  array{username: string, customer_id: string, responsible_station: string}  $config
     * @param  GoOrder  $order
     * @return array<string, mixed>
     */
    public static function orderPayload(array $config, array $order): array
    {
        $weight = array_sum(array_column($order['packages'], 'weight_grams'));
        $address = static fn (array $party): array => [
            'name1' => $party['name'], 'street' => $party['street'], 'houseNumber' => $party['house_number'], 'zipCode' => $party['postcode'],
            'city' => $party['city'], 'country' => $party['country'], 'phoneNumber' => $party['phone'], 'email' => $party['email'],
        ];

        return [
            'responsibleStation' => $config['responsible_station'],
            'customerId' => $config['customer_id'],
            'shipment' => [
                'orderStatus' => 'Released',
                'service' => $order['service_code'],
                'weight' => number_format($weight / 1000, 1, '.', ''),
                'content' => mb_substr($order['contents'], 0, 40),
                'customerReference' => $order['reference'],
                'specialInstructions' => mb_substr($order['instructions'], 0, 100),
                'packageCount' => count($order['packages']),
                'pickup' => ['date' => $order['pickup_on'], 'timeFrom' => $order['pickup_from'], 'timeTill' => $order['pickup_to']],
            ],
            'consignorAddress' => $address($order['consignor']),
            'consigneeAddress' => $address($order['consignee']),
            'packages' => array_map(static fn (array $package): array => [
                'length' => $package['length_cm'], 'width' => $package['width_cm'], 'height' => $package['height_cm'], 'weight' => number_format($package['weight_grams'] / 1000, 1, '.', ''),
            ], $order['packages']),
            'label' => self::LABEL_PDF,
        ];
    }

    /**
     * One call to GO!. An error answer becomes a GoError with GO!'s own message, so the screen shows it literally.
     *
     * @param  array<string, mixed>|null  $body
     * @return array<array-key, mixed>
     *
     * @throws GoError
     */
    private function send(string $method, string $path, ?array $body): array
    {
        $config = $this->settings->config();
        if ($config['username'] === '' || $this->settings->password() === '') {
            throw new GoError('Vul eerst de GO!-gegevens in bij Beheer > Koppelingen > GO! Express.');
        }
        $request = Http::baseUrl($config['test'] ? self::TEST : self::LIVE)
            ->withBasicAuth($config['username'], $this->settings->password())
            ->acceptJson()
            ->timeout(self::TIMEOUT_SECONDS);
        try {
            $response = $method === 'get' ? $request->get($path) : $request->post($path, $body ?? []);
        } catch (ConnectionException) {
            throw new GoError('GO! is niet bereikbaar. Probeer het later opnieuw.', 0);
        }
        if ($response->status() === 401 || $response->status() === 403) {
            throw new GoError('GO! weigert de inlog: controleer gebruikersnaam en wachtwoord.', $response->status());
        }
        $json = $response->json();
        if (! $response->successful()) {
            throw new GoError(self::errorOf($response, is_array($json) ? $json : []), $response->status());
        }

        return is_array($json) ? $json : [];
    }

    /**
     * GO!'s own error text, short and without markup; otherwise the status.
     *
     * @param  array<array-key, mixed>  $json
     */
    private static function errorOf(Response $response, array $json): string
    {
        $parts = [];
        foreach (['message', 'error', 'errorMessage', 'detail'] as $key) {
            if (is_string($json[$key] ?? null) && trim($json[$key]) !== '') {
                $parts[] = trim($json[$key]);
            }
        }
        foreach (['errors', 'validationErrors'] as $key) {
            if (is_array($json[$key] ?? null)) {
                array_walk_recursive($json[$key], static function (mixed $value) use (&$parts): void {
                    if (is_string($value) && trim($value) !== '') {
                        $parts[] = trim($value);
                    }
                });
            }
        }
        $text = $parts === [] ? 'GO! gaf een fout (status '.$response->status().').' : 'GO!: '.implode(' ', array_unique($parts));

        return mb_substr(strip_tags($text), 0, 300);
    }

    /**
     * The first text value under one of the keys.
     *
     * @param  array<array-key, mixed>  $data
     * @param  list<string>  $keys
     */
    private static function text(array $data, array $keys): string
    {
        foreach ($keys as $key) {
            $value = $data[$key] ?? null;
            if (is_string($value) || is_int($value)) {
                return trim((string) $value);
            }
        }

        return '';
    }
}
