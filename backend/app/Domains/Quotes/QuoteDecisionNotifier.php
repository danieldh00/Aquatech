<?php

namespace App\Domains\Quotes;

use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Mail\MailTemplate;
use App\Domains\Mail\MailTexts;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

/**
 * Mails after a customer's answer on a quote, as the old app did: the customer gets a confirmation of an acceptance
 * (in the language of the quote) and the company gets a notice of both answers. Answers by staff send nothing. A
 * missing address skips that mail; a failing send is retried by the queue and never undoes the answer.
 */
final class QuoteDecisionNotifier
{
    /** The built-in confirmation; the Dutch one is editable per kind of quote (Beheer > Mail-opmaak, Melding: TAK-0406). */
    public const array TEXTS = [
        'nl' => [
            'subject' => 'Bevestiging: offerte {nummer} geaccordeerd',
            'body' => "Beste {klant},\n\nBedankt voor uw akkoord op offerte {nummer}{over} op {moment}, voor {bedrag} incl. btw.\n\nVia de link hieronder bekijkt u de geaccordeerde offerte met uw handtekening; daar kunt u hem ook als PDF opslaan.\nGeaccordeerde offerte bekijken: {link}\n\nWij nemen contact met u op om de werkzaamheden in te plannen.",
        ],
        'en' => [
            'subject' => 'Confirmation: quotation {nummer} approved',
            'body' => "Dear {klant},\n\nThank you for approving quotation {nummer}{over} on {moment}, for {bedrag} incl. VAT.\n\nUse the link below to view the approved quotation with your signature; you can also save it as a PDF there.\nView approved quotation: {link}\n\nWe will contact you to schedule the work.",
        ],
    ];

    public function __construct(private readonly QuoteBook $book, private readonly QuoteLink $link, private readonly InvoiceSettings $invoiceSettings) {}

    /** The customer accepted: confirmation to the customer and notice to the company. */
    public function accepted(string $quoteId): void
    {
        $quote = $this->book->fresh($quoteId);
        $acceptance = $quote->acceptance ?? [];
        $name = $this->text($acceptance['name'] ?? null);
        $link = $this->link->url($quote);
        $to = $this->address($quote->customer['email'] ?? null);
        if ($to !== null) {
            $language = $quote->language === 'en' ? 'en' : 'nl';
            $text = $language === 'nl' ? MailTexts::resolveForKind('quote_accepted', $quote->kind, self::TEXTS['nl']) : self::TEXTS['en'];
            $values = [
                'klant' => $name, 'nummer' => $quote->number, 'over' => $quote->title !== '' ? ' ('.$quote->title.')' : '',
                'moment' => $this->when($acceptance, $language), 'bedrag' => $this->amount($quote->total_cents, $language),
                'link' => $link, 'bedrijf' => $this->invoiceSettings->profile($quote->kind)['company_name'],
            ];
            Mail::to($to)->send((new QuoteDecisionMail(MailTemplate::subject($text['subject'], $values), $this->join(MailTemplate::paragraphs($text['body'], $values))))->forKind($quote->kind));
        }
        $company = $this->address($this->invoiceSettings->profile()['email']);
        if ($company !== null) {
            $lines = ["{$name} heeft offerte {$quote->number}".$this->forCustomer($quote).' geaccordeerd op '.$this->when($acceptance, 'nl').', voor '.$this->amount($quote->total_cents, 'nl').' incl. btw.'];
            Mail::to($company)->send(new QuoteDecisionMail("Offerte {$quote->number} geaccordeerd", $this->join([...$lines, $link !== null ? 'Offerte bekijken: '.$link : ''])));
        }
    }

    /** The customer declined: notice to the company with the reason. */
    public function declined(string $quoteId): void
    {
        $quote = $this->book->fresh($quoteId);
        $company = $this->address($this->invoiceSettings->profile()['email']);
        if ($company === null) {
            return;
        }
        $acceptance = $quote->acceptance ?? [];
        $name = trim($this->text($acceptance['name'] ?? null));
        $reason = trim($this->text($acceptance['reason'] ?? null));
        $link = $this->link->url($quote);
        $lines = [
            ($name !== '' ? $name : 'De klant')." heeft offerte {$quote->number}".$this->forCustomer($quote).' afgewezen op '.$this->when($acceptance, 'nl').'.',
            $reason !== '' ? 'Reden: '.$reason : '',
            $link !== null ? 'Offerte bekijken: '.$link : '',
        ];
        Mail::to($company)->send(new QuoteDecisionMail("Offerte {$quote->number} afgewezen", $this->join($lines)));
    }

    /** The customer asked for a new quote after this one expired: notice to its owner, or to the company without one. */
    public function renewalRequested(string $quoteId): void
    {
        $quote = $this->book->fresh($quoteId);
        $owner = $quote->owner_id === null ? null : User::query()->select(['id', 'email', 'disabled_at'])->whereKey($quote->owner_id)->first();
        $to = ($owner === null || $owner->isDisabled() ? null : $this->address($owner->email)) ?? $this->address($this->invoiceSettings->profile()['email']);
        if ($to === null) {
            return;
        }
        Mail::to($to)->send(new QuoteDecisionMail("Nieuwe offerte gevraagd voor {$quote->number}", $this->join([
            "Offerte {$quote->number}".$this->forCustomer($quote).' is verlopen. De klant vraagt via de offertepagina om een nieuwe offerte.',
            'Offerte openen: '.$this->link->base().'/app/offertes/'.$quote->id,
        ])));
    }

    private function forCustomer(Quote $quote): string
    {
        $name = trim((string) ($quote->customer['name'] ?? $quote->customer_name));

        return $name !== '' ? ' voor '.$name : '';
    }

    /**
     * @param  array<string, mixed>  $acceptance
     */
    private function when(array $acceptance, string $language): string
    {
        $at = is_string($acceptance['at'] ?? null) ? CarbonImmutable::parse($acceptance['at']) : CarbonImmutable::now();

        $local = $at->setTimezone('Europe/Amsterdam')->locale($language);

        return $local instanceof CarbonImmutable ? $local->isoFormat($language === 'en' ? 'D MMMM YYYY [at] HH:mm' : 'D MMMM YYYY [om] HH:mm') : $at->format('d-m-Y H:i');
    }

    private function amount(int $cents, string $language): string
    {
        return '€ '.number_format($cents / 100, 2, $language === 'en' ? '.' : ',', $language === 'en' ? ',' : '.');
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private function address(mixed $value): ?string
    {
        return is_string($value) && filter_var(trim($value), FILTER_VALIDATE_EMAIL) !== false ? trim($value) : null;
    }

    /**
     * @param  list<string>  $lines
     */
    private function join(array $lines): string
    {
        return implode("\n\n", array_values(array_filter($lines, static fn (string $line): bool => $line !== '')));
    }
}
