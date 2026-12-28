<?php

namespace App\Domains\ServiceRequests;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\PersonData\CustomerRecordSource;
use App\Domains\Klanten\PersonData\PersonDataSource;
use App\Domains\Klanten\PersonData\PersonScrub;
use App\Domains\Klanten\PersonData\PersonSheet;
use Illuminate\Database\Eloquent\Builder;

/**
 * The meldingen (service requests) of a customer under the AVG (Melding: TAK-0188): exported, and on erasure the
 * name, contact data, address, the customer's own description, the reply to it and the internal note are erased and the photos are
 * deleted. Kind, status and dates stay. A melding that still runs (new or being handled) blocks erasing.
 */
final class ServiceRequestPersonData implements PersonDataSource
{
    private const int EXPORT_LIMIT = 2000;

    public function tables(): array
    {
        return ['service_requests', 'service_request_photos'];
    }

    public function sheets(Customer $customer): array
    {
        $rows = [];
        foreach ($this->query($customer)->select(['id', 'number', 'kind', 'status', 'subject', 'description', 'customer_name', 'address', 'phone', 'email', 'preferred', 'reply', 'note', 'created_at'])
            ->orderBy('created_at')->limit(self::EXPORT_LIMIT)->get() as $request) {
            $rows[] = [
                $request->number, ServiceRequest::KINDS[$request->kind] ?? $request->kind, ServiceRequest::STATUSES[$request->status] ?? $request->status,
                $request->subject, $request->description, $request->customer_name, $request->address, $request->phone, $request->email,
                $request->preferred, $request->reply, $request->note, $request->created_at?->toIso8601String(),
            ];
        }
        $photos = ServiceRequestPhoto::query()->whereIn('request_id', $this->query($customer)->select('id'))->count();

        return [
            new PersonSheet('Meldingen', ['Nummer', 'Soort', 'Status', 'Onderwerp', 'Omschrijving', 'Naam', 'Adres', 'Telefoon', 'E-mailadres', 'Voorkeur', 'Antwoord', 'Interne notitie', 'Gemeld op'], $rows),
            new PersonSheet("Foto's bij meldingen", ['Aantal foto\'s'], [[$photos]]),
        ];
    }

    public function blockers(Customer $customer): array
    {
        $numbers = PersonScrub::strings($this->query($customer)->whereIn('status', ServiceRequest::OPEN)->orderBy('number')->pluck('number')->all());

        return $numbers === [] ? [] : ['Melding nog in behandeling: '.implode(', ', $numbers)];
    }

    public function retainedDebtorIds(Customer $customer): array
    {
        return [];
    }

    public function anonymize(Customer $customer): array
    {
        $photos = PersonScrub::count(ServiceRequestPhoto::query()->whereIn('request_id', $this->query($customer)->select('id'))->delete());
        $count = $this->query($customer)->update([
            'customer_name' => CustomerRecordSource::ANONYMOUS_NAME, 'subject' => 'Verwijderd', 'description' => '', 'address' => '',
            'phone' => '', 'email' => '', 'preferred' => '', 'reply' => '', 'note' => '', 'updated_at' => now(),
        ]);

        return ['service_requests' => $count, 'service_request_photos' => $photos];
    }

    /**
     * Every melding of the customer.
     *
     * @return Builder<ServiceRequest>
     */
    private function query(Customer $customer): Builder
    {
        return ServiceRequest::query()->where('customer_id', $customer->id);
    }
}
