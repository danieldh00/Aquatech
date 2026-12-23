<?php

namespace App\Domains\Quotes;

use App\Domains\Invoices\InvoiceSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

/**
 * Mails after a customer's answer on a quote, as the old app did: the customer gets a confirmation of an acceptance
 * (in the language of the quote) and the company gets a notice of both answers. Answers by staff send nothing. A
 * missing address skips that mail; a failing send is retried by the queue and never undoes the answer.
 */
final class QuoteDecisionNotifier
{
    /** @var array<string, array<string, string>> */
    private const array TEXTS = [
        'nl' => [
            'subject' => 'Bevestiging: offerte :number geaccordeerd',
            'greeting' => 'Beste :name,',
            'thanks' => 'Bedankt voor uw akkoord op offerte :number:about op :when, voor :amount incl. btw.',
            'link' => 'Via de link hieronder bekijkt u de geaccordeerde offerte met uw handtekening; daar kunt u hem ook als PDF opslaan.',
            'next' => 'Wij nemen contact met u op om de werkzaamheden in te plannen.',
            'button' => 'Geaccordeerde offerte bekijken',
        ],
        'en' => [
            'subject' => 'Confirmation: quotation :number approved',
            'greeting' => 'Dear :name,',
            'thanks' => 'Thank you for approving quotation :number:about on :when, for :amount incl. VAT.',
            'link' => 'Use the link below to view the approved quotation with your signature; you can also save it as a PDF there.',
            'next' => 'We will contact you to schedule the work.',
            'button' => 'View approved quotation',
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
            $t = self::TEXTS[$language];
            $about = $quote->title !== '' ? ' ('.$quote->title.')' : '';
            $lines = [
                strtr($t['greeting'], [':name' => $name]),
                strtr($t['thanks'], [':number' => $quote->number, ':about' => $about, ':when' => $this->when($acceptance, $language), ':amount' => $this->amount($quote->total_cents, $language)]),
                $link !== null ? $t['link']."\n".$t['button'].': '.$link : '',
                $t['next'],
            ];
            Mail::to($to)->send((new QuoteDecisionMail(strtr($t['subject'], [':number' => $quote->number]), $this->join($lines)))->forKind($quote->kind));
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
