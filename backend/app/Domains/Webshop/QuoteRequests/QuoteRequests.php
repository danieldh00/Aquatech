<?php

namespace App\Domains\Webshop\QuoteRequests;

use App\Domains\Mail\MailAccount;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use App\Domains\Quotes\QuoteRefused;
use App\Domains\Settings\CompanyProfile;
use App\Domains\Settings\Modules;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\Orders\OrderRefused;
use App\Domains\Webshop\ShopPricer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * A business customer asks for a quote from the cart instead of checking out (ADR 0094), as in the old shop. That makes a
 * concept in Quotes through QuoteBook (never sent: an employee checks and sends it) and notes it to the company. Prices
 * and VAT come from ShopPricer for this customer, never from the shop. The same cart within DUPLICATE_MINUTES gives the
 * earlier quote back instead of a second one.
 *
 * @phpstan-import-type PricedCart from ShopPricer
 * @phpstan-import-type ShopCustomer from \App\Domains\Klanten\ShopCustomers
 * @phpstan-import-type Draft from QuoteBook
 */
final class QuoteRequests
{
    public const int DUPLICATE_MINUTES = 10;

    public function __construct(
        private readonly ShopPricer $pricer,
        private readonly QuoteBook $book,
        private readonly Settings $settings,
        private readonly MailAccount $mail,
        private readonly CompanyProfile $company,
        private readonly Modules $modules,
    ) {}

    /**
     * Whether this cart may become a quote request: the module webshop-offerte is on, the buyer is business, everything is orderable
     * and the amount excl. VAT reaches the minimum.
     *
     * @param  PricedCart  $cart
     */
    public function offered(array $cart, Buyer $buyer): bool
    {
        return $this->modules->isOn('webshop-offerte')
            && $buyer->isBusiness()
            && $cart['ok'] && $cart['missing'] === [] && $cart['lines'] !== []
            && $cart['totals']['excl_cents'] >= $this->settings->int('shopQuoteRequestMinEuro') * 100;
    }

    /**
     * Makes the concept quote for the signed-in business customer.
     *
     * @param  ShopCustomer  $customer
     * @param  list<array{code: string, qty: int}>  $wanted
     * @return array{quote: Quote, duplicate: bool}
     *
     * @throws OrderRefused
     */
    public function request(string $userId, array $customer, Buyer $buyer, array $wanted): array
    {
        $cart = $this->pricer->price($wanted, $buyer);
        if (! $this->offered($cart, $buyer)) {
            throw new OrderRefused(409, 'quote_request_not_possible');
        }
        $marker = self::markerOf($cart);

        $made = DB::transaction(function () use ($userId, $customer, $cart, $marker): array {
            // Serialised per account: a double click finds the first quote.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['webshop:quote-request:'.$userId]);
            $recent = Quote::query()->select(Quote::COLUMNS)
                ->where('owner_id', $userId)->whereNull('deleted_at')
                ->where('created_at', '>', now()->subMinutes(self::DUPLICATE_MINUTES))
                ->where('internal_note', 'like', '%'.$marker.'%')
                ->first();
            if ($recent !== null) {
                return ['quote' => $recent, 'duplicate' => true];
            }
            try {
                $quote = $this->book->create(self::draftOf($customer, $cart, $marker), $userId);
            } catch (QuoteRefused) {
                throw new OrderRefused(409, 'quote_request_not_possible');
            }

            return ['quote' => $quote, 'duplicate' => false];
        });

        if (! $made['duplicate']) {
            DB::afterCommit(fn () => $this->notify($made['quote'], $customer, $cart));
        }

        return $made;
    }

    /**
     * The mark of this cart (codes and quantities) in the internal note, to recognise a repeat.
     *
     * @param  PricedCart  $cart
     */
    private static function markerOf(array $cart): string
    {
        $parts = array_map(static fn (array $line): string => $line['code'].':'.$line['qty'], $cart['lines']);
        sort($parts);

        return '[aanvraag:'.substr(hash('sha256', implode('|', $parts)), 0, 24).']';
    }

    /**
     * The quote as QuoteBook takes it: business prices excl. VAT per line, the customer from the customer card.
     *
     * @param  ShopCustomer  $customer
     * @param  PricedCart  $cart
     * @return Draft
     */
    private static function draftOf(array $customer, array $cart, string $marker): array
    {
        $company = $customer['company_name'] ?? null;
        $date = now()->toDateString();
        $lines = [];
        foreach ($cart['lines'] as $line) {
            $lines[] = [
                'article_id' => $line['article_id'],
                'code' => mb_substr($line['code'], 0, 60),
                'description' => mb_substr($line['name'], 0, 500),
                'quantity_hundredths' => $line['qty'] * 100,
                'unit' => mb_substr($line['unit'] !== '' ? $line['unit'] : 'st', 0, 12),
                'unit_price_cents' => $line['unit_excl_cents'],
                'vat_rate' => $line['vat_rate'],
                'section' => 'materiaal',
            ];
        }

        return [
            'customer_id' => $customer['id'],
            'title' => $company !== null && $company !== '' ? 'Aanvraag webshop – '.$company : 'Aanvraag via de webshop',
            'customer' => [
                'name' => $company !== null && $company !== '' ? $company : $customer['name'],
                'contact' => $company !== null && $company !== '' ? $customer['name'] : null,
                'email' => $customer['email'],
                'vat_number' => $customer['vat_number'],
            ],
            'internal_note' => "Aangevraagd door de klant vanuit de webshopwinkelwagen ({$date}). Prijzen zijn de zakelijke webshopprijzen excl. btw; controleer ze, vul het adres aan en verstuur de offerte zelf.\n{$marker}",
            'lines' => $lines,
        ];
    }

    /**
     * Notes the request to the company e-mail address, through the queue. A failure never undoes the quote.
     *
     * @param  ShopCustomer  $customer
     * @param  PricedCart  $cart
     */
    private function notify(Quote $quote, array $customer, array $cart): void
    {
        try {
            $to = $this->company->get()['email'];
            if ($this->mail->source() === 'none' || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
                Log::warning('Quote request note not sent: no mail or company address', ['quote' => $quote->id]);

                return;
            }
            Mail::to($to)->queue(new QuoteRequestMail(
                number: $quote->number,
                name: $customer['name'],
                company: (string) ($customer['company_name'] ?? ''),
                email: $customer['email'],
                lineCount: count($cart['lines']),
                exclCents: $cart['totals']['excl_cents'],
            ));
        } catch (Throwable $exception) {
            Log::error('Quote request note not queued', ['quote' => $quote->id, 'error' => $exception::class]);
        }
    }
}
