<?php

namespace App\Domains\Locations\Http;

use App\Domains\Klanten\Customer;
use App\Domains\Locations\Locations;
use App\Models\User;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The overview of all dossiers as Excel, like the two exports of the old Klantdossiers screen: a sheet per address
 * (Locaties) and a sheet per customer (Klantdossiers, with the customer account). A customer's figures add up the
 * addresses where the customer appears, so an address shared by two customers counts for both.
 */
final class ExportLocationsController
{
    /** @var list<string> */
    public const array LOCATION_HEADER = ['Adres', 'Klant(en)', 'Installaties', 'Opgeleverd', 'Meldingen', 'Open meldingen', "Foto's", 'Laatst opgeleverd', 'Laatste activiteit'];

    /** @var list<string> */
    public const array CUSTOMER_HEADER = ['Klant', 'Klantaccount', 'Adres(sen)', 'Installaties', 'Opgeleverd', "Foto's", 'Laatst opgeleverd', 'Laatste activiteit'];

    public function __invoke(Request $request, Locations $locations, XlsxWriter $writer): Response
    {
        $list = $locations->list();
        $locationRows = [];
        $customers = [];
        foreach ($list as $location) {
            $address = str_replace("\n", ', ', $location['address']);
            $locationRows[] = [
                $address, implode('; ', $location['customers']), $location['installations'], $location['completed'], $location['requests'],
                $location['open_requests'], $location['photos'], self::day($location['last_completed_on']), self::moment($location['last_activity']),
            ];
            foreach ($location['customers'] as $name) {
                $customers[$name] ??= ['addresses' => [], 'installations' => 0, 'completed' => 0, 'photos' => 0, 'last_completed_on' => '', 'last_activity' => ''];
                $customers[$name]['addresses'][] = $address;
                $customers[$name]['installations'] += $location['installations'];
                $customers[$name]['completed'] += $location['completed'];
                $customers[$name]['photos'] += $location['photos'];
                $customers[$name]['last_completed_on'] = max($customers[$name]['last_completed_on'], $location['last_completed_on']);
                $customers[$name]['last_activity'] = max($customers[$name]['last_activity'], $location['last_activity']);
            }
        }
        ksort($customers, SORT_NATURAL | SORT_FLAG_CASE);

        // Login emails are customer contact data: only with the rights for customers and their contact details, like the customer list. One query per chunk, never one per customer.
        $accounts = [];
        if ($request->user()?->hasRight('klanten.inzien') === true && $request->user()->hasRight('gegevens.klantcontact')) {
            $names = array_map('strval', array_keys($customers));
            foreach (array_chunk($names, 500) as $chunk) {
                $links = [];
                foreach (Customer::query()->select(['id', 'name', 'user_id'])->whereNotNull('user_id')->whereIn(DB::raw('lower(name)'), array_map(mb_strtolower(...), $chunk))->get() as $customer) {
                    $links[mb_strtolower($customer->name)] = $customer->user_id;
                }
                $emails = User::query()->whereIn('id', array_values($links))->pluck('email', 'id');
                foreach ($links as $name => $userId) {
                    $email = $emails[$userId] ?? '';
                    $accounts[$name] = is_string($email) ? $email : '';
                }
            }
        }
        $customerRows = [];
        foreach ($customers as $name => $figures) {
            $customerRows[] = [
                (string) $name, $accounts[mb_strtolower((string) $name)] ?? '', implode('; ', $figures['addresses']), $figures['installations'], $figures['completed'],
                $figures['photos'], self::day($figures['last_completed_on']), self::moment($figures['last_activity']),
            ];
        }
        $bytes = $writer->build([
            ['name' => 'Locaties', 'header' => self::LOCATION_HEADER, 'rows' => $locationRows],
            ['name' => 'Klantdossiers', 'header' => self::CUSTOMER_HEADER, 'rows' => $customerRows],
        ]);

        return new Response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="klantdossiers.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }

    private static function day(string $date): string
    {
        return $date === '' ? '' : Carbon::parse($date)->format('d-m-Y');
    }

    private static function moment(string $iso): string
    {
        return $iso === '' ? '' : Carbon::parse($iso)->timezone('Europe/Amsterdam')->format('d-m-Y H:i');
    }
}
