<?php

namespace App\Domains\Inquiries;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\PersonData\PersonDataSource;
use App\Domains\Klanten\PersonData\PersonScrub;
use App\Domains\Klanten\PersonData\PersonSheet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Aanvragen under the AVG (ADR 0191): in the access export, and deleted when the person is erased (free text can hold
 * anything; the photo and the mails go with it). Of a customer: the linked ones and those sent from the customer's address. Of a guest (GuestInquiryData): by
 * e-mail address. Whoever wrote it counts, also when staff linked the aanvraag to another customer. An aanvraag that still runs blocks erasing.
 */
final class InquiryPersonData implements PersonDataSource
{
    private const int EXPORT_LIMIT = 2000;

    public function tables(): array
    {
        return ['inquiries', 'inquiry_photos', 'inquiry_messages', 'inquiry_files'];
    }

    public function sheets(Customer|string $person): array
    {
        $rows = [];
        $mails = [];
        foreach ($this->query($person)->withExists('photo')->with(['messages' => static fn (Relation $messages) => $messages->orderBy('sent_at'), 'messages.files:id,tenant_id,inquiry_message_id,name'])->orderBy('created_at')->limit(self::EXPORT_LIMIT)->get() as $inquiry) {
            $rows[] = [
                $inquiry->created_at?->setTimezone('Europe/Amsterdam')->toDateTimeString(), $inquiry->number(), Inquiry::SITES[$inquiry->site]['label'] ?? $inquiry->site,
                Inquiry::KINDS[$inquiry->kind] ?? $inquiry->kind, Inquiry::STATUSES[$inquiry->status] ?? $inquiry->status, $inquiry->name, $inquiry->email, $inquiry->phone,
                $inquiry->address, $inquiry->reference, $inquiry->message, $inquiry->photo_exists ? 'Ja' : 'Nee', $inquiry->note,
            ];
            foreach ($inquiry->messages as $message) {
                $mails[] = [
                    $message->sent_at->setTimezone('Europe/Amsterdam')->toDateTimeString(), $inquiry->number(), $message->direction === InquiryMessage::IN ? 'Ontvangen' : 'Verstuurd', $message->name, $message->email,
                    $message->subject, $message->body, $message->files->pluck('name')->implode(', '),
                ];
            }
        }

        return [new PersonSheet('Aanvragen', ['Datum', 'Nummer', 'Site', 'Soort', 'Status', 'Naam', 'E-mailadres', 'Telefoon', 'Adres', 'Bestelnummer', 'Bericht', 'Foto', 'Interne notitie'], $rows),
            new PersonSheet('Mail bij aanvragen', ['Datum', 'Nummer', 'Richting', 'Naam', 'E-mailadres', 'Onderwerp', 'Bericht', 'Bijlagen'], $mails)];
    }

    public function blockers(Customer|string $person): array
    {
        $numbers = [];
        foreach ($this->query($person)->where('status', '!=', Inquiry::CLOSED)->orderBy('created_at')->get(['id', 'site', 'sequence']) as $inquiry) {
            $numbers[] = $inquiry->number();
        }

        return $numbers === [] ? [] : ['Aanvraag nog niet afgehandeld: '.implode(', ', $numbers)];
    }

    public function retainedDebtorIds(Customer $customer): array
    {
        return [];
    }

    public function anonymize(Customer|string $person): array
    {
        return ['inquiries' => PersonScrub::count($this->query($person)->delete())];
    }

    /**
     * @return Builder<Inquiry>
     */
    private function query(Customer|string $person): Builder
    {
        $emails = $person instanceof Customer ? PersonScrub::emailsOf($person) : [$person];
        $query = Inquiry::query()->where(static function (Builder $match) use ($emails, $person): void {
            $match->where(static fn (Builder $sent) => $sent->whereRaw('lower(email) = any(?)', ['{'.implode(',', array_map(static fn (string $email): string => '"'.addcslashes($email, '"\\').'"', $emails)).'}']));
            if ($person instanceof Customer) {
                $match->orWhere('customer_id', $person->id);
            }
        });

        return $query;
    }
}
